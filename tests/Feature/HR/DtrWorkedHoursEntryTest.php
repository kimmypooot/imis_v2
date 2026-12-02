<?php

namespace Tests\Feature\HR;

use App\Models\AuditLog;
use App\Models\DtrAdjustment;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * An employee on an Office Order enters the hours they worked on /my/dtr
 * instead of a time in and out. The hours count up to what their schedule
 * requires that day (8 on the regular schedule, 10 on a compressed work
 * week); a short day is undertime; there is no lateness without times.
 */
class DtrWorkedHoursEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-24 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_a_full_days_hours_are_credited_and_shown_as_employee_entered(): void
    {
        $employee = $this->employeeOn('Regular');

        $this->enter($employee, ['date' => '2026-11-10', 'hours' => 8, 'remark' => 'Office Order No. 123, field validation'])
            ->assertRedirect()->assertSessionHas('status')->assertSessionHasNoErrors();

        $saved = DtrAdjustment::query()->sole();
        $this->assertSame('hours', $saved->kind);
        $this->assertSame(480, $saved->worked_minutes);
        $this->assertNull($saved->time_in);
        $this->assertTrue($saved->entered_by_employee);

        $this->actingAs($employee->user)->get('/my/dtr?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('sheets.0.rows.9.in', null)
            ->where('sheets.0.rows.9.minutes', 480)
            ->where('sheets.0.rows.9.late_minutes', 0)
            ->where('sheets.0.rows.9.undertime_minutes', 0)
            ->where('sheets.0.rows.9.status', 'present')
            ->where('sheets.0.rows.9.remark', 'Employee-entered: Office Order No. 123, field validation')
            ->where('sheets.0.rows.9.adjustment.hours', 8)
            ->where('sheets.0.rows.9.adjustment.by_employee', true));

        $audit = AuditLog::query()->where('event', 'dtr_adjustment.saved')->sole();
        $this->assertSame(8, $audit->metadata['entries'][0]['hours']);
    }

    public function test_a_short_day_is_undertime_and_never_late(): void
    {
        $employee = $this->employeeOn('Regular');

        $this->enter($employee, ['date' => '2026-11-10', 'hours' => 5.5, 'remark' => 'Office Order, half-day meeting'])->assertSessionHasNoErrors();

        $this->actingAs($employee->user)->get('/my/dtr?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('sheets.0.rows.9.minutes', 330)
            ->where('sheets.0.rows.9.undertime_minutes', 150)
            ->where('sheets.0.rows.9.late_minutes', 0)
            ->where('sheets.0.rows.9.status', 'undertime'));
    }

    public function test_more_hours_than_the_schedule_requires_count_only_the_requirement(): void
    {
        $employee = $this->employeeOn('Regular');

        $this->enter($employee, ['date' => '2026-11-10', 'hours' => 10, 'remark' => 'Office Order, long day'])->assertSessionHasNoErrors();

        $this->actingAs($employee->user)->get('/my/dtr?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('sheets.0.rows.9.minutes', 480)
            ->where('sheets.0.rows.9.undertime_minutes', 0)
            ->where('sheets.0.rows.9.status', 'present'));
    }

    public function test_ten_hours_is_a_full_day_on_a_compressed_work_week(): void
    {
        $employee = $this->employeeOn('Compressed');

        $this->enter($employee, ['date' => '2026-11-10', 'hours' => 10, 'remark' => 'Office Order, field work'])->assertSessionHasNoErrors();
        $this->enter($employee, ['date' => '2026-11-11', 'hours' => 8, 'remark' => 'Office Order, field work'])->assertSessionHasNoErrors();

        $this->actingAs($employee->user)->get('/my/dtr?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('sheets.0.rows.9.minutes', 600)
            ->where('sheets.0.rows.9.undertime_minutes', 0)
            ->where('sheets.0.rows.10.minutes', 480)
            ->where('sheets.0.rows.10.undertime_minutes', 120));
    }

    public function test_hours_on_a_day_off_are_not_counted(): void
    {
        $employee = $this->employeeOn('Regular');

        $this->enter($employee, ['date' => '2026-11-07', 'hours' => 8, 'remark' => 'Office Order, Saturday duty'])->assertSessionHasNoErrors();

        $this->actingAs($employee->user)->get('/my/dtr?month=2026-11')->assertInertia(fn (Assert $page) => $page
            ->where('sheets.0.rows.6.minutes', 0)
            ->where('sheets.0.rows.6.undertime_minutes', 0));
    }

    public function test_times_and_hours_cannot_be_given_together_and_the_hours_must_make_sense(): void
    {
        $employee = $this->employeeOn('Regular');

        foreach ([
            ['date' => '2026-11-10', 'time_in' => '08:00', 'hours' => 8, 'remark' => 'x'],
            ['date' => '2026-11-10', 'hours' => 0, 'remark' => 'x'],
            ['date' => '2026-11-10', 'hours' => 25, 'remark' => 'x'],
            ['date' => '2026-11-10', 'hours' => 'eight', 'remark' => 'x'],
            ['date' => '2026-11-10', 'hours' => 8, 'remark' => ''],
        ] as $entry) {
            $this->enter($employee, $entry)->assertSessionHasErrors();
        }

        $this->assertSame(0, DtrAdjustment::query()->count());
    }

    public function test_clearing_the_hours_takes_back_the_entry(): void
    {
        $employee = $this->employeeOn('Regular');
        $this->enter($employee, ['date' => '2026-11-10', 'hours' => 8, 'remark' => 'Office Order']);

        $this->enter($employee, ['date' => '2026-11-10', 'time_in' => null, 'time_out' => null, 'hours' => null, 'remark' => ''])->assertSessionHas('status');

        $this->assertSame(0, DtrAdjustment::query()->count());
    }

    public function test_the_preview_works_out_the_hours_without_saving(): void
    {
        $employee = $this->employeeOn('Regular');

        $this->actingAs($employee->user)->postJson('/my/dtr/preview', ['entries' => [['date' => '2026-11-10', 'hours' => 6]]])
            ->assertOk()
            ->assertJsonPath('days.2026-11-10.minutes', 360)
            ->assertJsonPath('days.2026-11-10.undertime_minutes', 120)
            ->assertJsonPath('days.2026-11-10.late_minutes', 0);

        $this->assertSame(0, DtrAdjustment::query()->count());
    }

    public function test_the_supervisor_sees_the_hours_to_verify(): void
    {
        $supervisor = User::factory()->create();
        $employee = $this->employeeOn('Regular');
        $employee->forceFill(['immediate_supervisor_id' => $supervisor->id])->save();

        $this->enter($employee, ['date' => '2026-11-10', 'hours' => 7.5, 'remark' => 'Office Order, site visit'])->assertSessionHasNoErrors();

        $this->actingAs($supervisor)->get('/dtr/entries')->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.hours', 7.5)
            ->where('entries.0.time_in', null)
            ->where('entries.0.remark', 'Office Order, site visit'));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function enter(Employee $employee, array $entry): TestResponse
    {
        return $this->actingAs($employee->user)->post('/my/dtr/adjustments', ['entries' => [$entry], 'certify' => true]);
    }

    private function employeeOn(string $schedule): Employee
    {
        $employee = Employee::factory()->create();
        EmployeeWorkSchedule::factory()->create([
            'employee_id' => $employee->id,
            'work_schedule_id' => WorkSchedule::query()->where('name', 'like', "{$schedule}%")->firstOrFail()->id,
            'valid_from' => '2026-01-01',
            'valid_to' => null,
        ]);

        return $employee;
    }
}
