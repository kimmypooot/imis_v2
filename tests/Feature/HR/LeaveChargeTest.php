<?php

namespace Tests\Feature\HR;

use App\Enums\EmploymentStatus;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\WorkSchedule;
use App\Support\HR\Leave\LeaveApplications;
use App\Support\HR\Leave\LeaveCharge;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * CSC OM No. 26, s. 2026 (IV.1): a day of vacation or sick leave on the
 * 10-hour compressed workweek costs 1.25 days of credits; an 8-hour day, 1.
 * Other leaves, and dates before the setting's date, cost 1 a day.
 */
class LeaveChargeTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LeaveTypeSeeder::class);
        Holiday::query()->delete();
        $this->employee = Employee::factory()->create(['employment_status' => EmploymentStatus::Permanent]);
        $this->follow('Compressed%');
    }

    public function test_vacation_on_the_compressed_workweek_costs_one_and_a_quarter_a_day_and_friday_is_not_a_working_day(): void
    {
        $preview = $this->preview('VL', '2027-02-01', '2027-02-05');

        $this->assertSame([4.0, 5.0], [$preview['working_days'], $preview['days']]);
    }

    public function test_a_half_day_costs_five_eighths(): void
    {
        $preview = $this->preview('SL', '2027-02-02', '2027-02-02', halfDay: true);

        $this->assertSame([0.5, 0.625], [$preview['working_days'], $preview['days']]);
    }

    public function test_leaves_under_special_laws_cost_one_a_day(): void
    {
        $this->assertSame(3.0, $this->charge('SPL', ['2027-02-02', '2027-02-03', '2027-02-04']));
        $this->assertSame(3.0, $this->charge('WL', ['2027-02-02', '2027-02-03', '2027-02-04']));
    }

    public function test_a_day_before_the_setting_s_date_is_charged_one_for_one(): void
    {
        $this->assertSame(2.0, $this->charge('VL', ['2026-12-29', '2026-12-30']));
    }

    public function test_the_eight_hour_days_of_a_friday_holiday_week_cost_one(): void
    {
        Holiday::query()->create(['date' => '2027-02-12', 'name' => 'A Friday holiday', 'type' => 'regular']);

        $this->assertSame(2.0, $this->charge('VL', ['2027-02-08', '2027-02-09']));
        $this->assertSame(2.5, $this->charge('VL', ['2027-02-02', '2027-02-03']));
    }

    public function test_flexible_hours_staff_are_charged_one_a_day(): void
    {
        $other = Employee::factory()->create(['employment_status' => EmploymentStatus::Permanent]);
        $flexible = WorkSchedule::query()->where('name', 'like', 'Regular Flexible%')->firstOrFail();
        EmployeeWorkSchedule::factory()->create(['employee_id' => $other->id, 'work_schedule_id' => $flexible->id, 'valid_from' => '2026-01-01']);

        $charge = app(LeaveCharge::class)->forDates($other, LeaveType::query()->where('code', 'VL')->sole(), ['2027-02-02', '2027-02-03']);

        $this->assertSame(2.0, $charge);
    }

    public function test_compensatory_time_off_follows_the_work_calendar_hours_on_any_date(): void
    {
        // A 10-hour day takes 10 hours (1.25 days of credits), even before the setting's date.
        $this->assertSame(2.5, $this->charge('CTO', ['2026-12-29', '2026-12-30']));

        // The 8-hour days of a Friday-holiday week take 8 hours.
        Holiday::query()->create(['date' => '2027-02-12', 'name' => 'A Friday holiday', 'type' => 'regular']);
        $this->assertSame(2.0, $this->charge('CTO', ['2027-02-08', '2027-02-09']));
    }

    private function follow(string $like): void
    {
        $schedule = WorkSchedule::query()->where('name', 'like', $like)->firstOrFail();
        EmployeeWorkSchedule::factory()->create(['employee_id' => $this->employee->id, 'work_schedule_id' => $schedule->id, 'valid_from' => '2026-01-01']);
    }

    /**
     * @param  array<int, string>  $dates
     */
    private function charge(string $code, array $dates): float
    {
        return app(LeaveCharge::class)->forDates($this->employee, LeaveType::query()->where('code', $code)->sole(), $dates);
    }

    /**
     * @return array<string, mixed>
     */
    private function preview(string $code, string $from, string $to, bool $halfDay = false): array
    {
        Carbon::setTestNow('2027-01-04 09:00:00');

        return app(LeaveApplications::class)->preview($this->employee, [
            'leave_type_id' => LeaveType::query()->where('code', $code)->sole()->id,
            'date_from' => $from,
            'date_to' => $to,
            'is_half_day' => $halfDay,
        ]);
    }
}
