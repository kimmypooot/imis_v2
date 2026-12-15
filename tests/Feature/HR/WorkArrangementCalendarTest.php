<?php

namespace Tests\Feature\HR;

use App\Models\BiometricImport;
use App\Models\BiometricPunch;
use App\Models\Employee;
use App\Models\EmployeeWorkSchedule;
use App\Models\Holiday;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkArrangementWeek;
use App\Models\WorkSchedule;
use App\Support\HR\Dtr\DailyTimeRecord;
use App\Support\HR\Dtr\WorkArrangementCalendar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * CSC OM No. 26, s. 2026 (II): a week whose Friday is a holiday or work
 * suspension is worked as 8-hour days from Monday to Thursday; otherwise
 * the compressed workweek's 10-hour days stand.
 */
class WorkArrangementCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_friday_holiday_makes_the_week_regular_and_other_holidays_do_not(): void
    {
        Holiday::query()->create(['date' => '2026-06-12', 'name' => 'Independence Day', 'type' => 'regular']);
        Holiday::query()->create(['date' => '2026-04-09', 'name' => 'Araw ng Kagitingan', 'type' => 'regular']);

        $weeks = (new WorkArrangementCalendar)->weeks(Carbon::parse('2026-04-06'), Carbon::parse('2026-06-12'));

        $this->assertSame('regular', $weeks['2026-06-08']['arrangement']);
        $this->assertSame('Independence Day falls on a Friday', $weeks['2026-06-08']['reason']);
        $this->assertSame('cww', $weeks['2026-04-06']['arrangement']);
        $this->assertSame('cww', $weeks['2026-06-01']['arrangement']);
    }

    public function test_a_week_set_by_hrd_replaces_what_the_holidays_say(): void
    {
        Holiday::query()->create(['date' => '2027-05-07', 'name' => 'A Friday holiday', 'type' => 'regular']);
        WorkArrangementWeek::query()->create(['week_start' => '2027-05-03', 'arrangement' => 'cww', 'reason' => 'Central Office calendar']);
        WorkArrangementWeek::query()->create(['week_start' => '2027-05-10', 'arrangement' => 'regular', 'reason' => 'Friday suspension']);

        $weeks = (new WorkArrangementCalendar)->weeks(Carbon::parse('2027-05-03'), Carbon::parse('2027-05-14'));

        $this->assertSame(['cww', 'set'], [$weeks['2027-05-03']['arrangement'], $weeks['2027-05-03']['source']]);
        $this->assertSame('regular', $weeks['2027-05-10']['arrangement']);
    }

    public function test_the_compressed_schedule_follows_the_flexible_one_in_a_regular_week(): void
    {
        $cww = WorkSchedule::query()->where('name', 'like', 'Compressed%')->with('fallback')->firstOrFail();
        $calendar = new WorkArrangementCalendar;

        $regular = $calendar->scheduleFor($cww, 'regular');

        $this->assertSame([480, '09:00:00', '07:00:00', [5]], [$regular->required_minutes, $regular->latest_arrival, $regular->start_time, $regular->rest_weekdays]);
        $this->assertSame($cww->id === $regular->id, false);
        $this->assertSame($cww->required_minutes, $calendar->scheduleFor($cww, 'cww')->required_minutes);
        $this->assertNull($calendar->scheduleFor(null, 'regular'));
    }

    public function test_the_dtr_judges_a_compressed_employee_by_the_eight_hour_day_in_a_friday_holiday_week(): void
    {
        Holiday::query()->create(['date' => '2026-06-12', 'name' => 'Independence Day', 'type' => 'regular']);
        $employee = Employee::factory()->create(['biometric_id' => '906']);
        $cww = WorkSchedule::query()->where('name', 'like', 'Compressed%')->firstOrFail();
        EmployeeWorkSchedule::factory()->create(['employee_id' => $employee->id, 'work_schedule_id' => $cww->id, 'valid_from' => '2026-01-01']);
        $import = BiometricImport::factory()->create();
        foreach ([['2026-06-08', '08:45', '17:45'], ['2026-06-09', '09:15', '18:15'], ['2026-06-01', '08:45', '17:45']] as [$date, $in, $out]) {
            foreach ([$in, $out] as $time) {
                BiometricPunch::query()->create(['biometric_id' => '906', 'punched_at' => "{$date} {$time}:00", 'biometric_import_id' => $import->id]);
            }
        }

        $rows = app(DailyTimeRecord::class)->build($employee, Carbon::parse('2026-06-01'), Carbon::parse('2026-06-12'))['days']->keyBy('date');

        $this->assertSame(['present', 480, 0], [$rows['2026-06-08']['status'], $rows['2026-06-08']['minutes'], $rows['2026-06-08']['late_minutes']]);
        $this->assertSame(['late', 465, 15], [$rows['2026-06-09']['status'], $rows['2026-06-09']['minutes'], $rows['2026-06-09']['late_minutes']]);
        $this->assertSame(['late', 480, 45], [$rows['2026-06-01']['status'], $rows['2026-06-01']['minutes'], $rows['2026-06-01']['late_minutes']]);
        $this->assertSame('rest_day', $rows['2026-06-12']['status']);
    }

    public function test_hrd_sets_and_resets_a_week_and_staff_without_the_permission_cannot(): void
    {
        $hrd = $this->userWith(['dtr.manage']);

        $this->actingAs($hrd)->put('/admin/hr/dtr/work-calendar', ['week_start' => '2027-03-01', 'arrangement' => 'regular', 'reason' => 'Suspension'])->assertRedirect();
        $this->assertDatabaseHas('work_arrangement_weeks', ['week_start' => '2027-03-01', 'arrangement' => 'regular', 'reason' => 'Suspension']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'work_schedule.saved']);

        $this->actingAs($hrd)->put('/admin/hr/dtr/work-calendar', ['week_start' => '2027-03-02', 'arrangement' => 'regular'])->assertSessionHasErrors('week_start');

        $this->actingAs($hrd)->delete('/admin/hr/dtr/work-calendar/2027-03-01')->assertRedirect();
        $this->assertDatabaseMissing('work_arrangement_weeks', ['week_start' => '2027-03-01']);

        $this->actingAs($this->userWith([]))->put('/admin/hr/dtr/work-calendar', ['week_start' => '2027-03-01', 'arrangement' => 'regular'])->assertForbidden();
    }

    public function test_the_page_lays_out_the_year_by_week(): void
    {
        Holiday::query()->create(['date' => '2026-06-12', 'name' => 'Independence Day', 'type' => 'regular']);

        $this->actingAs($this->userWith(['dtr.view']))->get('/admin/hr/dtr/work-calendar?year=2026')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/HR/Dtr/WorkCalendar')
                ->where('year', 2026)
                ->where('canManage', false)
                ->where('weeks', fn ($weeks) => collect($weeks)->firstWhere('week_start', '2026-06-08')['arrangement'] === 'regular'
                    && collect(collect($weeks)->firstWhere('week_start', '2026-06-08')['days'])->pluck('kind')->all() === ['regular', 'regular', 'regular', 'regular', 'holiday']));
    }

    public function test_any_employee_can_view_the_calendar_but_not_change_it(): void
    {
        Holiday::query()->create(['date' => '2026-06-12', 'name' => 'Independence Day', 'type' => 'regular']);
        $staff = $this->userWith([]);

        $this->actingAs($staff)->get('/my/work-calendar?year=2026')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Portal/WorkCalendar')
                ->where('year', 2026)
                ->missing('canManage')
                ->where('weeks', fn ($weeks) => collect($weeks)->firstWhere('week_start', '2026-06-08')['arrangement'] === 'regular'));

        $this->actingAs($staff)->put('/admin/hr/dtr/work-calendar', ['week_start' => '2027-03-01', 'arrangement' => 'regular'])->assertForbidden();
        $this->actingAs($staff)->get('/my/work-calendar?year=1999')->assertNotFound();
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
