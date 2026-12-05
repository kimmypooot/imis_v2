<?php

namespace Tests\Feature\HR;

use App\Enums\EmploymentStatus;
use App\Enums\UnitType;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\HR\Dtr\WorkArrangementCalendar;
use App\Support\HR\Leave\HolidayCalendar;
use App\Support\HR\Leave\LeaveApplications;
use App\Support\HR\Leave\WorkingDays;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ScopedHolidaysAndFamilyVisitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_holiday_limited_to_a_field_office_is_not_a_day_off_elsewhere(): void
    {
        Holiday::query()->delete();
        $regional = OrganizationalUnit::factory()->create(['unit_type' => UnitType::RegionalSupportUnit]);
        $field = OrganizationalUnit::factory()->create(['unit_type' => UnitType::FieldOffice]);
        Holiday::query()->create(['date' => '2030-03-13', 'name' => 'Charter Day', 'type' => 'regular', 'offices' => [(string) $field->id]]);

        $inField = Employee::factory()->for(User::factory()->state(['organizational_unit_id' => $field->id]))->create();
        $inRegional = Employee::factory()->for(User::factory()->state(['organizational_unit_id' => $regional->id]))->create();

        $workingDays = new WorkingDays;
        $this->assertSame(4.0, $workingDays->count('2030-03-11', '2030-03-15', false, false, $inField));
        $this->assertSame(5.0, $workingDays->count('2030-03-11', '2030-03-15', false, false, $inRegional));
    }

    public function test_a_regional_holiday_covers_every_support_unit(): void
    {
        $unit = OrganizationalUnit::factory()->create(['unit_type' => UnitType::RegionalSupportUnit]);
        $holiday = new Holiday(['offices' => [Holiday::REGIONAL]]);

        $this->assertTrue($holiday->appliesToUnit($unit->id));
        $this->assertFalse($holiday->appliesToUnit(OrganizationalUnit::factory()->create(['unit_type' => UnitType::FieldOffice])->id));
    }

    public function test_family_visit_is_for_marked_officials_two_days_a_month(): void
    {
        $this->seed(LeaveTypeSeeder::class);
        $type = LeaveType::query()->where('code', 'FVP')->sole();
        $employee = Employee::factory()->create(['employment_status' => EmploymentStatus::Permanent, 'original_appointment_date' => '2015-01-05']);
        $preview = fn (string $from, string $to) => app(LeaveApplications::class)->preview($employee, ['leave_type_id' => $type->id, 'date_from' => $from, 'date_to' => $to]);

        $this->assertArrayHasKey('leave_type_id', $preview('2030-03-11', '2030-03-12')['issues']);

        $employee->forceFill(['family_visit_eligible' => true])->save();
        $this->assertArrayNotHasKey('leave_type_id', $preview('2030-03-11', '2030-03-12')['issues']);
        $this->assertArrayHasKey('date_to', $preview('2030-03-11', '2030-03-13')['issues']);
    }

    public function test_a_local_holiday_does_not_change_the_regional_work_arrangement_week(): void
    {
        Holiday::query()->delete();
        $field = OrganizationalUnit::factory()->create(['unit_type' => UnitType::FieldOffice]);
        Holiday::query()->create(['date' => '2030-03-15', 'name' => 'Charter Day', 'type' => 'regular', 'offices' => [(string) $field->id]]);

        $this->assertSame('cww', (new WorkArrangementCalendar)->arrangementOn(Carbon::parse('2030-03-13')));
        $this->assertCount(0, (new HolidayCalendar)->everywhere('2030-03-01', '2030-03-31'));
        $this->assertCount(1, (new HolidayCalendar)->between('2030-03-01', '2030-03-31', $field->id, true));
        $this->assertCount(0, (new HolidayCalendar)->between('2030-03-01', '2030-03-31', null, true));
    }

    public function test_hr_switch_family_visit_eligibility_from_one_list(): void
    {
        $this->seed(LeaveTypeSeeder::class);
        $employee = Employee::factory()->create();
        $hr = $this->hrUser();

        $this->actingAs($hr)->put("/admin/hr/leave/family-visit/{$employee->id}", ['eligible' => true])->assertSessionHasNoErrors();
        $this->assertTrue($employee->fresh()->family_visit_eligible);

        $this->get('/admin/hr/leave/family-visit')->assertInertia(fn ($page) => $page->component('Admin/HR/Leave/FamilyVisit')
            ->where('employees', fn ($rows) => collect($rows)->firstWhere('id', $employee->id)['eligible'] === true));

        $this->put("/admin/hr/leave/family-visit/{$employee->id}", ['eligible' => false]);
        $this->assertFalse($employee->fresh()->family_visit_eligible);
    }

    private function hrUser(): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'leave.manage'], ['display_name' => 'leave.manage']));
        $user->roles()->attach($role);

        return $user;
    }
}
