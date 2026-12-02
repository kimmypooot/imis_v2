<?php

namespace Tests\Feature\Admin;

use App\Models\Employee;
use App\Models\Permission;
use App\Models\PlantillaItem;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Adding a user with an employment status: plantilla staff take their
 * position from a plantilla item, while casual, contractual, Job Order and
 * Contract of Service workers hold no item and get a designation instead.
 */
class UserEmploymentStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_contract_of_service_worker_is_added_with_their_status_and_designation_and_no_plantilla_item(): void
    {
        Notification::fake();

        $this->actingAs($this->userWith('users.create', 'plantilla.manage'))->post('/users', $this->person([
            'employment_status' => 'contract_of_service',
            'designation' => 'Driver',
        ]))->assertSessionHasNoErrors()->assertSessionHas('status');

        $user = User::query()->where('email', 'juan@example.test')->sole();
        $this->assertSame('Driver', $user->position);
        $this->assertSame('contract_of_service', $user->employee->employment_status->value);
        $this->assertSame(0, $user->employee->plantillaAppointments()->count());
    }

    public function test_a_non_plantilla_status_never_takes_a_plantilla_item(): void
    {
        Notification::fake();
        $item = PlantillaItem::query()->create(['item_number' => 'T-9', 'position_title' => 'Administrative Officer IV', 'salary_grade' => 15]);

        foreach (['casual', 'contractual', 'job_order', 'contract_of_service'] as $status) {
            $this->actingAs($this->userWith('users.create', 'plantilla.manage'))->post('/users', $this->person([
                'employment_status' => $status,
                'plantilla_item_id' => $item->id,
            ]))->assertSessionHasErrors('plantilla_item_id');
        }

        $this->assertSame(0, User::query()->where('email', 'juan@example.test')->count());
    }

    public function test_a_plantilla_status_keeps_the_position_from_the_item_and_ignores_a_designation(): void
    {
        Notification::fake();
        $item = PlantillaItem::query()->create(['item_number' => 'T-10', 'position_title' => 'Administrative Officer IV', 'salary_grade' => 15]);

        $this->actingAs($this->userWith('users.create', 'plantilla.manage'))->post('/users', $this->person([
            'employment_status' => 'permanent',
            'plantilla_item_id' => $item->id,
            'designation' => 'Driver',
        ]))->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'juan@example.test')->sole();
        $this->assertSame('permanent', $user->employee->employment_status->value);
        $this->assertSame('Administrative Officer IV', $user->position);
    }

    public function test_setting_a_status_is_part_of_the_appointment_and_needs_plantilla_manage(): void
    {
        Notification::fake();

        $this->actingAs($this->userWith('users.create'))->post('/users', $this->person(['employment_status' => 'contract_of_service', 'designation' => 'Driver']))
            ->assertSessionHasErrors('employment_status');
        $this->actingAs($this->userWith('users.create'))->post('/users', $this->person(['employment_status' => 'nonsense']))
            ->assertSessionHasErrors('employment_status');

        // Without one, the account is made as before: status not set.
        $this->actingAs($this->userWith('users.create'))->post('/users', $this->person())->assertSessionHasNoErrors();
        $this->assertNull(User::query()->where('email', 'juan@example.test')->sole()->employee->employment_status);
    }

    public function test_the_user_list_offers_the_statuses_and_carries_each_persons_status(): void
    {
        $user = User::factory()->create(['position' => 'Driver']);
        Employee::factory()->for($user)->create(['employment_status' => 'contract_of_service']);

        $this->actingAs($this->userWith('users.view', 'plantilla.manage'))->get('/users')->assertInertia(fn (Assert $page) => $page
            ->where('employmentStatusOptions.0', ['value' => 'permanent', 'label' => 'Permanent', 'plantilla' => true])
            ->where('employmentStatusOptions.6', ['value' => 'contract_of_service', 'label' => 'Contract of Service', 'plantilla' => false])
            ->where('users', fn ($users) => collect($users)->firstWhere('id', $user->id)['employment_status'] === 'contract_of_service'));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function person(array $overrides = []): array
    {
        return ['first_name' => 'Juan', 'last_name' => 'Dela Cruz', 'email' => 'juan@example.test', ...$overrides];
    }

    private function userWith(string ...$permissions): User
    {
        $role = Role::factory()->create();
        $user = User::factory()->create();
        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]));
        }
        $user->roles()->attach($role);

        return $user;
    }
}
