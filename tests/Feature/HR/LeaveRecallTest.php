<?php

namespace Tests\Feature\HR;

use App\Enums\EmploymentStatus;
use App\Enums\LeaveApplicationStatus;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\Holiday;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Notifications\LeaveApplicationUpdate;
use App\Support\HR\Dtr\DailyTimeRecord;
use App\Support\HR\Leave\LeaveCredits;
use App\Support\HR\Leave\WorkingDays;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Recalling an approved leave: the employee is called back, or the leave is
 * cut short. The days from the recall date on are taken off the leave and
 * their credits given back; the days already taken stay.
 */
class LeaveRecallTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    private User $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->travelTo('2026-06-01 09:00:00');
        $this->seed(LeaveTypeSeeder::class);
        Holiday::query()->delete();
        $this->hrd = $this->userWith(['leave.manage', 'leave.view']);
        $this->employee = Employee::factory()->for(User::factory()->create(['sex' => 'female']))->create([
            'employment_status' => EmploymentStatus::Permanent,
            'original_appointment_date' => '2020-01-02',
        ]);
        $this->credit(10);
        EmployeeWorkSchedule::factory()->create([
            'employee_id' => $this->employee->id,
            'work_schedule_id' => WorkSchedule::query()->where('name', 'like', 'Regular Flexible%')->firstOrFail()->id,
            'valid_from' => '2026-01-01',
        ]);
    }

    public function test_recalling_from_the_first_day_gives_every_credit_back(): void
    {
        Notification::fake();
        $application = $this->approvedLeave('2026-06-15', '2026-06-19');
        $this->assertEqualsWithDelta(5.0, app(LeaveCredits::class)->balance($this->employee, $this->vl()), 0.0001);

        $this->actingAs($this->hrd)->post("/admin/hr/leave/applications/{$application->id}/recall", ['effective_date' => '2026-06-12', 'reason' => 'Needed at the office'])
            ->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertSame(LeaveApplicationStatus::Recalled, $application->status);
        $this->assertEqualsWithDelta(5.0, (float) $application->recalled_days, 0.0001);
        $this->assertEqualsWithDelta(10.0, app(LeaveCredits::class)->balance($this->employee, $this->vl()), 0.0001);
        $this->assertDatabaseHas('audit_logs', ['event' => 'leave_application.recalled', 'target_id' => $application->id]);
        Notification::assertSentTo($this->employee->user, LeaveApplicationUpdate::class);
    }

    public function test_recalling_midway_keeps_the_days_already_taken(): void
    {
        $application = $this->approvedLeave('2026-06-15', '2026-06-19');

        $this->actingAs($this->hrd)->post("/admin/hr/leave/applications/{$application->id}/recall", ['effective_date' => '2026-06-17', 'reason' => 'Called back'])
            ->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertSame(LeaveApplicationStatus::Approved, $application->status);
        $this->assertSame('2026-06-16', $application->date_to->toDateString());
        $this->assertEqualsWithDelta(2.0, (float) $application->days, 0.0001);
        $this->assertEqualsWithDelta(2.0, (float) $application->days_with_pay, 0.0001);
        $this->assertEqualsWithDelta(3.0, (float) $application->recalled_days, 0.0001);
        $this->assertEqualsWithDelta(8.0, app(LeaveCredits::class)->balance($this->employee, $this->vl()), 0.0001);

        // The DTR reads the shorter leave: the 16th is leave, the 17th no longer is.
        $this->travelTo('2026-06-25 09:00:00');
        $days = app(DailyTimeRecord::class)->build($this->employee, Carbon::parse('2026-06-15'), Carbon::parse('2026-06-19'))['days']->keyBy('date');
        $this->assertSame(['leave', 'absent'], [$days['2026-06-16']['status'], $days['2026-06-17']['status']]);
    }

    public function test_the_days_without_pay_are_given_up_first(): void
    {
        // 10 credits are on the card; the 13 working days of VL were approved as 10 with pay and 3 without.
        $application = $this->approvedLeave('2026-06-15', '2026-07-01', withPay: 10.0, withoutPay: 3.0, days: 13.0);
        $balanceBefore = app(LeaveCredits::class)->balance($this->employee, $this->vl());

        // Recalling the last 2 days gives no credits back: they were without pay.
        $this->actingAs($this->hrd)->post("/admin/hr/leave/applications/{$application->id}/recall", ['effective_date' => '2026-06-30', 'reason' => 'Called back'])->assertSessionHasNoErrors();

        $application->refresh();
        $this->assertEqualsWithDelta(1.0, (float) $application->days_without_pay, 0.0001);
        $this->assertEqualsWithDelta(10.0, (float) $application->days_with_pay, 0.0001);
        $this->assertEqualsWithDelta($balanceBefore, app(LeaveCredits::class)->balance($this->employee, $this->vl()), 0.0001);
    }

    public function test_only_an_approved_leave_with_days_left_can_be_recalled_by_hrd_with_a_reason(): void
    {
        $application = $this->approvedLeave('2026-06-15', '2026-06-19');
        $url = "/admin/hr/leave/applications/{$application->id}/recall";

        $this->actingAs($this->employee->user)->post($url, ['effective_date' => '2026-06-16', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($this->hrd)->post($url, ['effective_date' => '2026-06-16'])->assertSessionHasErrors('reason');
        // The leave ended before that date.
        $this->actingAs($this->hrd)->post($url, ['effective_date' => '2026-06-22', 'reason' => 'x'])->assertSessionHasErrors('effective_date');

        $application->forceFill(['status' => LeaveApplicationStatus::Disapproved])->save();
        $this->actingAs($this->hrd)->post($url, ['effective_date' => '2026-06-16', 'reason' => 'x'])->assertSessionHasErrors('effective_date');
    }

    public function test_a_recalled_leave_frees_its_dates_to_be_filed_again(): void
    {
        $application = $this->approvedLeave('2026-06-15', '2026-06-19');
        $this->actingAs($this->hrd)->post("/admin/hr/leave/applications/{$application->id}/recall", ['effective_date' => '2026-06-15', 'reason' => 'Called back'])->assertSessionHasNoErrors();

        $this->assertSame(0, LeaveApplication::query()->holdingDays()->count());
    }

    private function vl(): LeaveType
    {
        return LeaveType::query()->where('code', 'VL')->sole();
    }

    private function credit(float $days): void
    {
        app(LeaveCredits::class)->postManual($this->employee, [
            'leave_type_id' => $this->vl()->id, 'kind' => 'opening', 'entry_date' => '2026-01-01', 'amount' => $days, 'particulars' => 'Opening balance',
        ], User::factory()->create());
    }

    /** An approved leave, with the credits charged as approval would. */
    private function approvedLeave(string $from, string $to, ?float $withPay = null, float $withoutPay = 0.0, ?float $days = null): LeaveApplication
    {
        $working = $days ?? (float) app(WorkingDays::class)->count($from, $to, false, false, $this->employee);
        $withPay ??= $working;
        $application = LeaveApplication::query()->create([
            'employee_id' => $this->employee->id,
            'leave_type_id' => $this->vl()->id,
            'reference_number' => 'LV-2026-'.str_pad((string) (LeaveApplication::query()->count() + 1), 5, '0', STR_PAD_LEFT),
            'date_from' => $from,
            'date_to' => $to,
            'days' => $working,
            'working_days' => $working,
            'days_with_pay' => $withPay,
            'days_without_pay' => $withoutPay,
            'charges' => ['VL' => $withPay],
            'status' => LeaveApplicationStatus::Approved,
            'submitted_at' => now(),
            'decided_at' => now(),
        ]);
        app(LeaveCredits::class)->deductLeave($this->employee, $this->vl(), $withPay, today(), "VL taken, {$application->reference_number}", $this->hrd);

        return $application;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function userWith(array $permissions): User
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
