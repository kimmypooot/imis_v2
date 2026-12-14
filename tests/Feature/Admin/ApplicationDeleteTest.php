<?php

namespace Tests\Feature\Admin;

use App\Enums\RoleName;
use App\Enums\Status;
use App\Models\Application;
use App\Models\ApplicationAccess;
use App\Models\ApplicationRole;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicationDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_the_delete_permission_is_forbidden(): void
    {
        $actor = $this->userWithPermissions('applications.update', 'applications.archive');
        $application = Application::factory()->create(['status' => Status::Inactive]);

        $this->actingAs($actor)->delete("/admin/applications/{$application->id}")->assertForbidden();

        $this->assertModelExists($application);
    }

    public function test_an_unused_active_system_can_be_deleted_and_is_audited(): void
    {
        $actor = $this->userWithPermissions('applications.delete');
        $application = Application::factory()->create(['status' => Status::Active, 'name' => 'Trial System']);

        $this->actingAs($actor)->delete("/admin/applications/{$application->id}")->assertSessionHasNoErrors();

        $this->assertModelMissing($application);
        $this->assertSame('Deleted system Trial System', AuditLog::query()->where('event', 'application.deleted')->sole()->description);
    }

    public function test_a_retired_system_is_deleted_with_its_roles_and_access(): void
    {
        $actor = $this->userWithPermissions('applications.delete');
        $application = Application::factory()->create(['status' => Status::Inactive]);
        $role = ApplicationRole::factory()->create(['application_id' => $application->id]);
        $access = ApplicationAccess::factory()->create(['application_id' => $application->id, 'application_role_id' => $role->id]);

        $this->actingAs($actor)->delete("/admin/applications/{$application->id}");

        $this->assertModelMissing($application);
        $this->assertModelMissing($role);
        $this->assertModelMissing($access);
    }

    public function test_an_active_system_with_users_cannot_be_deleted(): void
    {
        $actor = $this->userWithPermissions('applications.delete');
        $application = Application::factory()->create(['status' => Status::Active]);
        $role = ApplicationRole::factory()->create(['application_id' => $application->id]);
        ApplicationAccess::factory()->create(['application_id' => $application->id, 'application_role_id' => $role->id]);

        $this->actingAs($actor)->delete("/admin/applications/{$application->id}")->assertSessionHas('error');

        $this->assertModelExists($application);
    }

    public function test_only_a_super_admin_can_delete_a_system_role(): void
    {
        $role = ApplicationRole::factory()->create();
        $url = "/admin/applications/{$role->application_id}/roles/{$role->id}";

        $this->actingAs($this->userWithPermissions('applications.update', 'applications.delete'))->delete($url)->assertForbidden();
        $this->assertModelExists($role);

        $this->actingAs($this->superAdmin())->delete($url)->assertSessionHas('status');
        $this->assertModelMissing($role);
        $this->assertSame(1, AuditLog::query()->where('event', 'application.role_deleted')->count());
    }

    public function test_a_role_someone_holds_is_not_deleted(): void
    {
        $access = ApplicationAccess::factory()->create();

        $this->actingAs($this->superAdmin())
            ->delete("/admin/applications/{$access->application_id}/roles/{$access->application_role_id}")
            ->assertSessionHas('error');

        $this->assertModelExists($access);
    }

    public function test_a_role_of_another_system_is_not_found(): void
    {
        $role = ApplicationRole::factory()->create();
        $other = Application::factory()->create();

        $this->actingAs($this->superAdmin())->delete("/admin/applications/{$other->id}/roles/{$role->id}")->assertNotFound();
        $this->assertModelExists($role);
    }

    private function superAdmin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::factory()->create(['name' => RoleName::SuperAdmin->value]));

        return $user;
    }

    private function userWithPermissions(string ...$permissions): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        foreach ($permissions as $permission) {
            $role->permissions()->attach(
                Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]),
            );
        }

        $user->roles()->attach($role);

        return $user;
    }
}
