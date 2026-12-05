<?php

namespace Tests\Feature;

use App\Enums\EmploymentStatus;
use App\Models\Employee;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\User;
use App\Support\HR\Leave\LeaveApplications;
use App\Support\HR\Leave\LeaveCredits;
use App\Support\HR\LoyaltyAwards;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Leave rules brought in line with the CSC's Leave Administration Course for
 * Effectiveness (LACE), April 2026: leave without pay, and the leaves whose
 * limits the course spells out.
 */
class LeaveRulesFromLaceTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-01 09:00:00');
        $this->seed(LeaveTypeSeeder::class);
        $this->employee = Employee::factory()->create(['employment_status' => EmploymentStatus::Permanent, 'original_appointment_date' => '2015-01-05']);
    }

    public function test_leave_without_pay_is_not_allowed_while_there_are_credits_unless_on_secondment(): void
    {
        $this->credit('VL', 5);

        $issues = $this->preview('LWOP', '2026-06-15', '2026-06-19')['issues'];
        $this->assertStringContainsString('Leave without pay isn\'t allowed while you still have leave credits (VL 5)', $issues['attachment']);

        // The secondment order is attached: the exception.
        $this->assertArrayNotHasKey('attachment', $this->preview('LWOP', '2026-06-15', '2026-06-19', ['attachment' => UploadedFile::fake()->create('order.pdf', 10)])['issues']);
    }

    public function test_leave_without_pay_is_fine_once_the_credits_are_used_up(): void
    {
        $this->assertArrayNotHasKey('attachment', $this->preview('LWOP', '2026-06-15', '2026-06-19')['issues']);
    }

    public function test_leave_without_pay_is_for_one_year_at_most(): void
    {
        $attached = ['attachment' => UploadedFile::fake()->create('order.pdf', 10)];

        $this->assertArrayHasKey('date_to', $this->preview('LWOP', '2026-06-15', '2027-06-15', $attached)['issues']);
        $this->assertArrayNotHasKey('date_to', $this->preview('LWOP', '2026-06-15', '2027-06-14', $attached)['issues']);
    }

    public function test_leave_without_pay_beyond_the_allowance_breaks_continuity_for_the_loyalty_award(): void
    {
        // Joined the CSC on 2016-06-01: the 10-year award falls on 2026-06-01. 50 days of LWOP are allowed in those 10 years.
        $this->employee->forceFill(['original_appointment_date' => '2016-06-01', 'csc_entry_date' => null])->save();
        $awards = app(LoyaltyAwards::class);

        $this->assertSame(0.0, $awards->lwop($this->employee)['days']);

        $this->lwop('2020-03-02', '2020-03-31', 22);
        $check = $awards->lwop($this->employee);
        $this->assertSame(10, $check['award']);
        $this->assertSame(50, $check['limit']);
        $this->assertSame(22.0, $check['days']);
        $this->assertTrue($check['within']);

        $this->lwop('2022-05-02', '2022-06-30', 41);
        $check = $awards->lwop($this->employee);
        $this->assertSame(63.0, $check['days']);
        $this->assertFalse($check['within']);
    }

    public function test_the_five_year_milestones_allow_twenty_five_days(): void
    {
        // Past the 10-year award: the next is at 15 years, and only the 5 years before it count.
        $this->employee->forceFill(['original_appointment_date' => '2012-01-02', 'csc_entry_date' => null])->save();

        $check = app(LoyaltyAwards::class)->lwop($this->employee);

        $this->assertSame(15, $check['award']);
        $this->assertSame(5, $check['period_years']);
        $this->assertSame(25, $check['limit']);
        $this->assertSame('2022-01-02', $check['from']);

        // Before the 5-year period: not counted.
        $this->lwop('2018-03-05', '2018-04-27', 40);
        $this->assertSame(0.0, app(LoyaltyAwards::class)->lwop($this->employee)['days']);
    }

    public function test_paternity_leave_may_start_before_the_birth_but_ends_within_sixty_days_after_it(): void
    {
        $this->employee->user->update(['sex' => 'male']);
        $file = ['attachment' => UploadedFile::fake()->create('proof.pdf', 10), 'event_date' => '2026-06-10'];

        // Before, during and after the delivery: fine.
        $issues = $this->preview('PL', '2026-06-08', '2026-06-12', $file)['issues'];
        $this->assertArrayNotHasKey('event_date', $issues);
        $this->assertArrayNotHasKey('date_to', $issues);

        // Ends after the 60 days: June 10 + 60 days is August 9.
        $late = $this->preview('PL', '2026-08-06', '2026-08-12', $file)['issues'];
        $this->assertStringContainsString('within 60 days of the Date of delivery', $late['date_to']);

        // The delivery date is needed.
        $this->assertArrayHasKey('event_date', $this->preview('PL', '2026-06-08', '2026-06-12', ['attachment' => $file['attachment']])['issues']);
    }

    public function test_a_leave_that_cannot_start_before_its_event_still_must_not(): void
    {
        // Special emergency leave is for after the calamity.
        $issues = $this->preview('SEL', '2026-06-08', '2026-06-09', ['event_date' => '2026-06-10'])['issues'];

        $this->assertStringContainsString('starts on or after', $issues['event_date']);
    }

    public function test_the_adoption_spouse_miscarriage_and_allocation_leaves_have_their_limits(): void
    {
        $this->employee->user->update(['sex' => 'male']);
        $file = ['attachment' => UploadedFile::fake()->create('proof.pdf', 10)];

        $this->assertArrayNotHasKey('date_to', $this->preview('ALS', '2026-06-08', '2026-06-16', $file)['issues']);
        $this->assertStringContainsString('at most 7 days per filing', $this->preview('ALS', '2026-06-08', '2026-06-18', $file)['issues']['date_to']);
        $this->assertStringContainsString('at most 7 days per filing', $this->preview('MLA', '2026-06-08', '2026-06-18', $file)['issues']['date_to']);

        // Miscarriage: 60 days (calendar), for women.
        $this->employee->user->update(['sex' => 'female']);
        $this->assertArrayNotHasKey('date_to', $this->preview('MLM', '2026-06-08', '2026-08-06', $file)['issues']);
        $this->assertStringContainsString('at most 60 days per filing', $this->preview('MLM', '2026-06-08', '2026-08-07', $file)['issues']['date_to']);
        $this->employee->user->update(['sex' => 'male']);
        $this->assertStringContainsString('for women only', $this->preview('MLM', '2026-06-08', '2026-06-12', $file)['issues']['leave_type_id']);
    }

    public function test_the_rehabilitation_privilege_is_at_most_six_months(): void
    {
        $this->assertArrayNotHasKey('date_to', $this->preview('RL', '2026-06-01', '2026-11-30')['issues']);
        $this->assertStringContainsString('at most 183 days per filing', $this->preview('RL', '2026-06-01', '2026-12-03')['issues']['date_to']);
    }

    public function test_no_vacation_or_sick_leave_is_earned_while_on_rehabilitation_leave(): void
    {
        $credits = app(LeaveCredits::class);
        $vl = $this->type('VL');

        // March 2026 has 22 weekdays; rehabilitation leave covers March 16 to 31 (12 of them).
        LeaveApplication::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->type('RL')->id, 'date_from' => '2026-03-16', 'date_to' => '2026-03-31', 'days' => 12, 'status' => 'approved']);

        $this->assertSame(12.0, $credits->rehabilitationDays($this->employee, Carbon::parse('2026-03-01'), Carbon::parse('2026-03-31')));
        $this->assertSame(0.0, $credits->rehabilitationDays($this->employee, Carbon::parse('2026-04-01'), Carbon::parse('2026-04-30')));

        $credits->accrueMonth(2026, 3, User::factory()->create(), [$this->employee->id]);
        $entry = $this->employee->leaveLedger()->where('leave_type_id', $vl->id)->where('kind', 'accrual')->sole();

        // 1.25 × (22 − 12) ÷ 22 = 0.568.
        $this->assertEqualsWithDelta(0.568, (float) $entry->amount, 0.001);
        $this->assertStringContainsString('rehabilitation leave', $entry->particulars);
    }

    private function lwop(string $from, string $to, float $days): void
    {
        LeaveApplication::query()->create(['employee_id' => $this->employee->id, 'leave_type_id' => $this->type('LWOP')->id, 'date_from' => $from, 'date_to' => $to, 'days' => $days, 'status' => 'approved']);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function preview(string $code, string $from, string $to, array $extra = []): array
    {
        return app(LeaveApplications::class)->preview($this->employee, ['leave_type_id' => $this->type($code)->id, 'date_from' => $from, 'date_to' => $to, ...$extra]);
    }

    private function credit(string $code, float $days): void
    {
        app(LeaveCredits::class)->postManual($this->employee, [
            'leave_type_id' => $this->type($code)->id, 'kind' => 'opening', 'entry_date' => '2026-01-01', 'amount' => $days, 'particulars' => 'Opening balance',
        ], User::factory()->create());
    }

    private function type(string $code): LeaveType
    {
        return LeaveType::query()->where('code', $code)->sole();
    }
}
