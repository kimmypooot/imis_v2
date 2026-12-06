<?php

namespace Tests\Feature\Portal;

use App\Enums\SalnStatus;
use App\Models\DataCorrectionRequest;
use App\Models\DtrAdjustment;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Saln;
use App\Models\SalnEvent;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkSchedule;
use Database\Seeders\SettingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class NeedsAttentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_nothing_waiting_gives_an_empty_list(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portal/Dashboard')
                ->missing('attention')
                ->loadDeferredProps(fn (Assert $reload) => $reload->where('attention', [])));
    }

    public function test_a_returned_saln_is_listed_with_the_committees_remarks(): void
    {
        $employee = Employee::factory()->create();
        $saln = Saln::factory()->create(['employee_id' => $employee->id, 'status' => SalnStatus::Returned]);
        SalnEvent::forceCreate(['saln_id' => $saln->id, 'action' => 'returned', 'remarks' => 'Update the acquisition cost of item 2', 'created_at' => now()]);

        $this->actingAs($employee->user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('attention.0.kind', 'returned')
                    ->where('attention.0.title', 'SALN 2025 returned for correction')
                    ->where('attention.0.meta', 'Update the acquisition cost of item 2')
                    ->where('attention.0.href', "/my/saln/{$saln->id}")));
    }

    public function test_an_hr_queue_shows_only_to_those_who_may_open_it_with_how_long_it_waited(): void
    {
        DataCorrectionRequest::factory()->create(['created_at' => now()->subDays(5)]);
        DataCorrectionRequest::factory()->create();

        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload->where('attention', [])));

        $this->actingAs($this->userWithPermission('data_corrections.review'))->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->has('attention', 1)
                    ->where('attention.0.key', 'data-corrections')
                    ->where('attention.0.group', 'others')
                    ->where('attention.0.title', 'Review 2 data-correction requests')
                    ->where('attention.0.count', 2)
                    ->where('attention.0.waiting', 5)
                    ->where('attention.0.flag', 'Waiting 5 days')
                    ->where('attention.0.href', '/admin/hr/corrections')));
    }

    public function test_when_an_item_turns_red_follows_hr_settings(): void
    {
        $this->seed(SettingSeeder::class);
        Setting::query()->where('key', 'attention_urgent_after_days')->firstOrFail()->forceFill(['value' => '7'])->save();
        DataCorrectionRequest::factory()->create(['created_at' => now()->subDays(5)]);

        $this->actingAs($this->userWithPermission('data_corrections.review'))->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('attention.0.waiting', 5)
                    ->where('attention.0.flag', null)));
    }

    public function test_last_months_dtr_reminder_turns_red_after_the_due_day(): void
    {
        // December 2026: the DTR is due on the 5th calendar day (ROO No. 299, s. 2026, the default).
        $this->travelTo('2026-12-04 09:00:00');
        $employee = Employee::factory()->create();
        EmployeeWorkSchedule::factory()->create(['employee_id' => $employee->id, 'work_schedule_id' => WorkSchedule::query()->firstOrFail()->id, 'valid_from' => '2026-01-01']);
        DtrAdjustment::factory()->create(['employee_id' => $employee->id, 'date' => '2026-11-10', 'kind' => 'times', 'time_in' => '08:00:00', 'time_out' => '17:00:00']);

        $this->actingAs($employee->user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('attention.0.key', 'dtr-generate')
                    ->where('attention.0.meta', 'Due 5 Dec: generate your daily time record for November 2026 to record it with HRD and print it')
                    ->where('attention.0.flag', null)));

        $this->travelTo('2026-12-08 09:00:00');
        $this->flushSession();

        $this->actingAs($employee->user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('attention.0.key', 'dtr-generate')
                    ->where('attention.0.flag', 'Overdue')));
    }

    public function test_days_entered_in_a_dtr_are_listed_for_the_supervisor(): void
    {
        $supervisor = User::factory()->create();
        $employee = Employee::factory()->create(['immediate_supervisor_id' => $supervisor->id]);
        DtrAdjustment::factory()->create(['employee_id' => $employee->id, 'entered_by_employee' => true]);

        $this->actingAs($supervisor)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('attention.0.key', 'dtr-entries')
                    ->where('attention.0.title', 'Verify 1 day entered in a DTR')
                    ->where('attention.0.meta', "{$employee->user->name} (1 day)")
                    ->where('attention.0.waiting', 0)
                    ->where('attention.0.flag', null)
                    ->where('attention.0.href', '/dtr/entries')));
    }

    public function test_urgent_items_come_first_and_your_own_items_last(): void
    {
        $reviewer = Employee::factory()->create(['user_id' => $this->userWithPermission('data_corrections.review')->id]);
        $staff = Employee::factory()->create(['immediate_supervisor_id' => $reviewer->user_id]);

        DataCorrectionRequest::factory()->create();
        DtrAdjustment::factory()->create(['employee_id' => $staff->id, 'entered_by_employee' => true, 'updated_at' => now()->subDays(4)]);
        $saln = Saln::factory()->create(['employee_id' => $reviewer->id, 'status' => SalnStatus::Returned]);
        SalnEvent::forceCreate(['saln_id' => $saln->id, 'action' => 'returned', 'remarks' => null, 'created_at' => now()->subDays(10)]);

        $this->actingAs($reviewer->user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('attention.0.key', 'dtr-entries')
                    ->where('attention.0.flag', 'Waiting 4 days')
                    ->where('attention.1.key', 'data-corrections')
                    ->where('attention.2.key', "saln-returned-{$saln->id}")
                    ->where('attention.2.group', 'own')
                    ->where('attention.2.waiting', 10)));
    }

    public function test_a_cleared_saln_is_not_listed(): void
    {
        $employee = Employee::factory()->create();
        Saln::factory()->create(['employee_id' => $employee->id, 'status' => SalnStatus::Cleared]);

        $this->actingAs($employee->user)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page
                ->loadDeferredProps(fn (Assert $reload) => $reload->where('attention', [])));
    }

    private function userWithPermission(string $permission): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission], ['display_name' => $permission]));
        $user->roles()->attach($role);

        return $user;
    }
}
