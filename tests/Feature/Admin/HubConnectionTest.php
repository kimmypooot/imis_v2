<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\ApplicationRole;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class HubConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['legacy.sso.hub_hosts' => [], 'app.url' => 'https://imis.example.test']);
        // Migrations register real hub systems (e.g. TIMS); these tests use their own.
        Application::query()->delete();
    }

    public function test_connecting_makes_launches_carry_a_sign_in_token_and_clears_legacy_role_urls(): void
    {
        $system = Application::factory()->create(['url' => 'http://hub.example.test:8050/sso', 'requires_access' => false]);
        $legacyRole = ApplicationRole::factory()->for($system)->create(['launch_url' => 'https://old.example.test/panel']);
        $ownRole = ApplicationRole::factory()->for($system)->create(['launch_url' => 'http://hub.example.test:8050/admin']);
        $admin = $this->userWithPermissions(['applications.view', 'applications.update']);

        $this->assertNull($this->launchToken($admin, $system));

        $this->actingAs($admin)->post("/admin/applications/{$system->id}/hub")->assertSessionHasNoErrors();

        $this->assertNotNull($system->fresh()->hub_connected_at);
        $this->assertNull($legacyRole->fresh()->launch_url);
        $this->assertSame('http://hub.example.test:8050/admin', $ownRole->fresh()->launch_url);
        $this->assertNotNull($this->launchToken($admin, $system));
        $this->assertDatabaseHas('audit_logs', ['event' => 'application.hub_connected']);

        $this->actingAs($admin)->get('/admin/applications')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('applications.0.hub.environment.0', ['key' => 'IMIS_SSO_URL', 'value' => 'https://imis.example.test/api/v1/sso/validate', 'note' => 'Where the system redeems the sign-in token.'])
            ->where('applications.0.hub.environment.1.value', 'hub.example.test:8050')
            ->has('applications.0.hub.environment', 4));
    }

    public function test_disconnecting_stops_the_tokens(): void
    {
        $system = Application::factory()->create(['url' => 'https://hub.example.test/sso', 'requires_access' => false]);
        $system->forceFill(['hub_connected_at' => now()])->save();
        $admin = $this->userWithPermissions(['applications.view', 'applications.update']);

        $this->actingAs($admin)->delete("/admin/applications/{$system->id}/hub")->assertSessionHasNoErrors();

        $this->assertNull($system->fresh()->hub_connected_at);
        $this->assertNull($this->launchToken($admin, $system));
    }

    public function test_starting_the_feed_makes_a_key_shown_only_once(): void
    {
        $system = Application::factory()->create(['url' => 'https://hub.example.test/sso']);
        $admin = $this->userWithPermissions(['applications.view', 'applications.update', 'executive.manage']);

        $this->actingAs($admin)->post("/admin/applications/{$system->id}/hub", ['feed' => true])->assertSessionHasNoErrors();

        $system->refresh();
        $this->assertSame('https://hub.example.test/api/imis/summary', $system->feed_url);
        $this->assertSame(48, strlen($system->feed_key));

        $this->actingAs($admin)->withSession(['hub_feed_key' => ['application_id' => $system->id, 'key' => $system->feed_key]])
            ->get('/admin/applications')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('applications.0.hub.environment.4.value', $system->feed_key));
        $this->actingAs($admin)->get('/admin/applications')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('applications.0.hub.environment.4.value', ''));
    }

    public function test_only_executive_managers_can_start_the_feed(): void
    {
        $system = Application::factory()->create(['url' => 'https://hub.example.test/sso']);
        $admin = $this->userWithPermissions(['applications.update']);

        $this->actingAs($admin)->post("/admin/applications/{$system->id}/hub", ['feed' => true])->assertSessionHasErrors('feed');

        $this->assertNull($system->fresh()->hub_connected_at);
        $this->assertNull($system->fresh()->feed_key);
    }

    public function test_a_system_without_a_launch_url_cannot_be_connected(): void
    {
        $system = Application::factory()->withoutUrl()->create();
        $admin = $this->userWithPermissions(['applications.update']);

        $this->actingAs($admin)->post("/admin/applications/{$system->id}/hub")->assertSessionHasErrors('url');

        $this->assertNull($system->fresh()->hub_connected_at);
    }

    public function test_people_who_cannot_edit_systems_cannot_connect_them(): void
    {
        $system = Application::factory()->create(['url' => 'https://hub.example.test/sso']);
        $viewer = $this->userWithPermissions(['applications.view']);

        $this->actingAs($viewer)->post("/admin/applications/{$system->id}/hub")->assertForbidden();
        $this->actingAs($viewer)->delete("/admin/applications/{$system->id}/hub")->assertForbidden();
    }

    private function launchToken(User $user, Application $system): ?string
    {
        $location = null;
        $this->actingAs($user)->get("/applications/{$system->id}/launch")
            ->assertInertia(function (AssertableInertia $page) use (&$location) {
                $location = $page->toArray()['props']['url'];
            });
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query['sso_token'] ?? null;
    }

    /**
     * @param  list<string>  $permissions
     */
    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]));
        }
        $user->roles()->attach($role);

        return $user;
    }
}
