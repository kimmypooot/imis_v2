<?php

namespace Tests\Feature\HR;

use App\Enums\AppointmentNature;
use App\Enums\EmploymentStatus;
use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\Permission;
use App\Models\PlantillaAppointment;
use App\Models\PlantillaItem;
use App\Models\Role;
use App\Models\SalarySchedule;
use App\Models\User;
use App\Support\PermissionCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * HR-4: plantilla items, who holds them (periods of service), and the
 * salary schedules that price them. The amounts below are made up for
 * the tests; real ones are entered by HR from the issuance.
 */
class PlantillaTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationalUnit $hrd;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');
        $this->hrd = OrganizationalUnit::factory()->create(['name' => 'Human Resource Division', 'short_name' => 'HRD']);
    }

    public function test_pages_need_plantilla_permissions_and_viewing_alone_cannot_change_anything(): void
    {
        $nobody = User::factory()->create();
        $this->actingAs($nobody)->get('/admin/hr/plantilla')->assertForbidden();
        $this->actingAs($nobody)->get('/admin/hr/salary-schedules')->assertForbidden();

        $viewer = $this->userWith(['plantilla.view']);
        $this->actingAs($viewer)->get('/admin/hr/plantilla')->assertOk()->assertInertia(fn (Assert $page) => $page->where('canManage', false));
        $this->actingAs($viewer)->post('/admin/hr/plantilla', $this->itemData())->assertForbidden();
        $this->actingAs($viewer)->post('/admin/hr/salary-schedules', $this->scheduleData())->assertForbidden();
    }

    public function test_the_item_form_suggests_position_titles_already_on_accounts_and_items(): void
    {
        $hr = $this->hr();
        $hr->forceFill(['position' => 'Senior Personnel Specialist (Senior Human Resource Specialist)'])->save();
        User::factory()->create(['position' => ' senior personnel specialist (senior human resource specialist) ']);
        User::factory()->create(['position' => 'Attorney V']);
        $this->item(['position_title' => 'Director II']);

        $this->actingAs($hr)->get('/admin/hr/plantilla')->assertInertia(fn (Assert $page) => $page
            ->where('itemForm.positionTitles', ['Attorney V', 'Director II', 'Senior Personnel Specialist (Senior Human Resource Specialist)']));
    }

    public function test_appointing_lists_staff_whose_position_matches_the_item_first(): void
    {
        $hr = $this->hr();
        $item = $this->item();
        $match = $this->employee();
        $match->user->forceFill(['name' => 'Zed Match', 'position' => ' administrative officer iv '])->save();
        $other = $this->employee();
        $other->user->forceFill(['name' => 'Ann Other', 'position' => 'Attorney V'])->save();

        $this->actingAs($hr)->get("/admin/hr/plantilla/{$item->id}")->assertInertia(fn (Assert $page) => $page
            ->where('appointForm.matches', 1)
            ->where('appointForm.employees.0.label', 'Position matches (Administrative Officer IV)')
            ->where('appointForm.employees.0.options', [['value' => $match->id, 'label' => 'Zed Match']])
            ->where('appointForm.employees.1.options', [['value' => $other->id, 'label' => 'Ann Other — Attorney V']]));

        // No match: one flat list, each with their current title.
        $match->user->forceFill(['position' => 'Director II'])->save();
        $this->actingAs($hr)->get("/admin/hr/plantilla/{$item->id}")->assertInertia(fn (Assert $page) => $page
            ->where('appointForm.matches', 0)
            ->where('appointForm.employees', [
                ['value' => $other->id, 'label' => 'Ann Other — Attorney V'],
                ['value' => $match->id, 'label' => 'Zed Match — Director II'],
            ]));
    }

    public function test_hr_adds_an_item_and_it_shows_as_vacant_priced_at_step_one(): void
    {
        $hr = $this->hr();
        $this->schedule();

        $this->actingAs($hr)->post('/admin/hr/plantilla', $this->itemData())->assertRedirect()->assertSessionHasNoErrors();
        $item = PlantillaItem::query()->sole();
        $this->assertDatabaseHas('audit_logs', ['event' => 'plantilla_item.created', 'target_id' => $item->id]);

        // The item number is unique.
        $this->actingAs($hr)->post('/admin/hr/plantilla', $this->itemData())->assertSessionHasErrors('item_number');

        $this->actingAs($hr)->get('/admin/hr/plantilla')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/HR/Plantilla/Index')
            ->where('items.0.status', 'vacant')
            ->where('items.0.office', 'HRD')
            ->where('items.0.monthly_salary', 30000)
            ->where('counts.vacant', 1)
            ->where('schedule.reference', 'NBC No. 601'));
    }

    public function test_items_are_listed_in_office_order_then_highest_grade_then_item_number(): void
    {
        $this->hrd->update(['sort_order' => 4]);
        $ord = OrganizationalUnit::factory()->create(['short_name' => 'ORD', 'sort_order' => 1]);
        $this->item(['item_number' => 'HRD-AO4-2', 'salary_grade' => 15]);
        $this->item(['item_number' => 'HRD-AO4-10', 'salary_grade' => 15]);
        $this->item(['item_number' => 'HRD-CHIEF-1', 'salary_grade' => 24]);
        $this->item(['item_number' => 'ORD-ADA-1', 'salary_grade' => 8, 'organizational_unit_id' => $ord->id]);

        $this->actingAs($this->hr())->get('/admin/hr/plantilla')->assertInertia(fn (Assert $page) => $page
            ->where('items.0.item_number', 'ORD-ADA-1')
            ->where('items.1.item_number', 'HRD-CHIEF-1')
            ->where('items.2.item_number', 'HRD-AO4-2')
            ->where('items.3.item_number', 'HRD-AO4-10'));
    }

    public function test_appointing_fills_the_item_and_the_holder_follows_it(): void
    {
        $item = $this->item();
        $employee = $this->employee();

        $this->actingAs($this->hr())->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($employee))
            ->assertSessionHasNoErrors();

        $appointment = PlantillaAppointment::query()->sole();
        $this->assertTrue($appointment->isOpen());
        $this->assertSame('Administrative Officer IV', $employee->user->fresh()->position);
        $this->assertSame(EmploymentStatus::Permanent, $employee->fresh()->employment_status);
        $this->assertDatabaseHas('audit_logs', ['event' => 'plantilla_appointment.appointed', 'target_id' => $appointment->id]);

        // A filled item can't take another appointment.
        $this->actingAs($this->hr())->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($this->employee()))
            ->assertSessionHasErrors('employee_id');
    }

    public function test_a_holder_whose_account_title_differs_from_the_item_is_flagged_until_the_promotion_is_recorded(): void
    {
        $hr = $this->hr();
        $lower = $this->item();
        $higher = $this->item(['item_number' => 'CSCB-AO5-1', 'position_title' => 'Administrative Officer V']);
        $employee = $this->employee();
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$lower->id}/appointments", $this->appointment($employee))->assertSessionHasNoErrors();

        // Same title apart from case and spacing: not flagged.
        $employee->user->forceFill(['position' => ' administrative  officer iv '])->save();
        $this->actingAs($hr)->get('/admin/hr/plantilla')->assertInertia(fn (Assert $page) => $page
            ->where('counts.title_differs', 0)
            ->where('items.0.holder.account_position', null));

        // The account says a promotion happened that the plantilla doesn't have.
        $employee->user->forceFill(['position' => 'Administrative Officer V'])->save();
        $this->actingAs($hr)->get('/admin/hr/plantilla')->assertInertia(fn (Assert $page) => $page
            ->where('counts.title_differs', 1)
            ->where('items.0.holder.account_position', 'Administrative Officer V'));

        $this->actingAs($hr)->post("/admin/hr/plantilla/{$higher->id}/appointments", $this->appointment($employee, ['nature' => 'promotion', 'date_from' => '2026-05-01']))
            ->assertSessionHasNoErrors();
        $this->actingAs($hr)->get('/admin/hr/plantilla')->assertInertia(fn (Assert $page) => $page->where('counts.title_differs', 0));
    }

    public function test_hr_is_notified_once_per_title_difference_and_again_for_a_new_one(): void
    {
        $hr = $this->hr();
        $bystander = User::factory()->create();
        $item = $this->item();
        $employee = $this->employee();
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($employee))->assertSessionHasNoErrors();

        // In step: nothing to tell.
        $this->artisan('imis:check-plantilla-titles')->assertSuccessful();
        $this->assertSame(0, $hr->notifications()->count());

        $employee->user->forceFill(['position' => 'Administrative Officer V'])->save();
        $this->artisan('imis:check-plantilla-titles')->assertSuccessful();
        $this->artisan('imis:check-plantilla-titles')->assertSuccessful();

        $notification = $hr->notifications()->sole();
        $this->assertSame('plantilla', $notification->data['kind']);
        $this->assertSame('/admin/hr/plantilla?view=title_differs', $notification->data['url']);
        $this->assertStringContainsString('account says Administrative Officer V, but they hold Administrative Officer IV (CSCB-AO4-1)', $notification->data['message']);
        $this->assertSame(0, $bystander->notifications()->count());

        // A different title is a new difference.
        $employee->user->forceFill(['position' => 'Administrative Officer III'])->save();
        $this->artisan('imis:check-plantilla-titles')->assertSuccessful();
        $this->assertSame(2, $hr->notifications()->count());
    }

    public function test_a_promotion_ends_the_previous_item_the_day_before(): void
    {
        $hr = $this->hr();
        $employee = $this->employee();
        $lower = $this->item(['item_number' => 'CSCB-AO2-1', 'position_title' => 'Administrative Officer II', 'salary_grade' => 11]);
        $higher = $this->item(['item_number' => 'CSCB-AO4-1', 'salary_grade' => 15]);

        $this->actingAs($hr)->post("/admin/hr/plantilla/{$lower->id}/appointments", $this->appointment($employee, ['date_from' => '2020-01-02']));
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$higher->id}/appointments", $this->appointment($employee, ['nature' => 'promotion', 'date_from' => '2026-03-01']))
            ->assertSessionHasNoErrors();

        $previous = PlantillaAppointment::query()->where('plantilla_item_id', $lower->id)->sole();
        $this->assertSame('2026-02-28', $previous->date_to->toDateString());
        $this->assertSame('Promotion to CSCB-AO4-1', $previous->end_reason);
        $this->assertNull($lower->fresh()->incumbency);

        // Removing the promotion by mistake reopens the previous period.
        $promotion = PlantillaAppointment::query()->where('plantilla_item_id', $higher->id)->sole();
        $this->actingAs($hr)->delete("/admin/hr/plantilla/{$higher->id}/appointments/{$promotion->id}")->assertSessionHasNoErrors();
        $this->assertNull($previous->fresh()->date_to);
        $this->assertSame('Administrative Officer II', $employee->user->fresh()->position);
    }

    public function test_a_promotion_moves_the_account_to_the_new_items_office_and_the_directory_feeds_follow(): void
    {
        config(['etts.api_token' => 'secret-token']);
        $hr = $this->hr();
        $msd = OrganizationalUnit::factory()->create(['name' => 'Management Services Division', 'short_name' => 'MSD']);
        $employee = $this->employee();
        $employee->user->forceFill(['organizational_unit_id' => $this->hrd->id])->save();
        $lower = $this->item(['item_number' => 'CSCB-AO2-1', 'position_title' => 'Administrative Officer II']);
        $higher = $this->item(['item_number' => 'CSCB-AO4-1', 'organizational_unit_id' => $msd->id]);

        $this->actingAs($hr)->post("/admin/hr/plantilla/{$lower->id}/appointments", $this->appointment($employee, ['date_from' => '2020-01-02']));
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$higher->id}/appointments", $this->appointment($employee, ['nature' => 'promotion', 'date_from' => '2026-03-01']))
            ->assertSessionHasNoErrors();

        $this->assertSame($msd->id, $employee->user->fresh()->organizational_unit_id);
        $feed = collect($this->withToken('secret-token')->getJson('/api/v1/etts/employees')->json('data'))->firstWhere('id', $employee->user_id);
        $this->assertSame('Administrative Officer IV', $feed['position']);

        // Undoing the promotion puts the account back at the old item's office.
        $promotion = PlantillaAppointment::query()->where('plantilla_item_id', $higher->id)->sole();
        $this->actingAs($hr)->delete("/admin/hr/plantilla/{$higher->id}/appointments/{$promotion->id}")->assertSessionHasNoErrors();
        $this->assertSame($this->hrd->id, $employee->user->fresh()->organizational_unit_id);
    }

    public function test_a_step_increment_opens_the_next_period_and_vacating_frees_the_item(): void
    {
        $hr = $this->hr();
        $this->schedule();
        $item = $this->item();
        $employee = $this->employee();
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($employee, ['date_from' => '2023-01-02']));
        $first = PlantillaAppointment::query()->sole();

        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments/{$first->id}/step-increment", ['step' => 1, 'date_from' => '2026-01-02'])
            ->assertSessionHasErrors('step');
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments/{$first->id}/step-increment", ['step' => 2, 'date_from' => '2026-01-02'])
            ->assertSessionHasNoErrors();

        $this->assertSame('2026-01-01', $first->fresh()->date_to->toDateString());
        $second = PlantillaAppointment::query()->whereNull('date_to')->sole();
        $this->assertSame(2, $second->step);
        $this->assertSame(AppointmentNature::StepIncrement, $second->nature);

        $this->actingAs($hr)->get("/admin/hr/plantilla/{$item->id}")->assertInertia(fn (Assert $page) => $page
            ->where('item.monthly_salary', 30500)
            ->has('history', 2)
            ->where('history.0.current', true));

        $this->actingAs($hr)->patch("/admin/hr/plantilla/{$item->id}/appointments/{$second->id}/vacate", ['date_to' => '2026-06-30', 'end_reason' => 'Retirement'])
            ->assertSessionHasNoErrors();
        $this->assertNull($item->fresh()->incumbency);
        $this->assertDatabaseHas('audit_logs', ['event' => 'plantilla_appointment.vacated']);
    }

    public function test_a_past_period_is_backfilled_on_a_filled_item_without_touching_the_current_one(): void
    {
        $hr = $this->hr();
        $this->schedule();
        $item = $this->item();
        $employee = $this->employee();
        $earlier = $this->employee();
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($employee, ['date_from' => '2024-01-02']));
        $current = PlantillaAppointment::query()->sole();
        $employee->user->forceFill(['position' => 'Unchanged Title'])->save();
        $past = ['employee_id' => $earlier->id, 'step' => 3, 'status' => 'permanent', 'nature' => 'original', 'date_from' => '2018-03-01', 'date_to' => '2023-12-31', 'end_reason' => 'Promotion'];

        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments/past", $past)->assertSessionHasNoErrors();

        $period = PlantillaAppointment::query()->where('employee_id', $earlier->id)->sole();
        $this->assertSame('2023-12-31', $period->date_to->toDateString());
        $this->assertTrue($current->fresh()->isOpen());
        $this->assertSame($employee->id, $item->fresh()->incumbency->employee_id);
        $this->assertSame('Unchanged Title', $employee->user->fresh()->position);
        $this->assertNull($earlier->user->fresh()->position);
        $this->assertDatabaseHas('audit_logs', ['event' => 'plantilla_appointment.past_recorded', 'target_id' => $period->id]);
    }

    public function test_a_past_period_may_not_overlap_the_item_holder_the_persons_service_or_reach_today(): void
    {
        $hr = $this->hr();
        $item = $this->item();
        $employee = $this->employee();
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($employee, ['date_from' => '2024-01-02']));
        $url = "/admin/hr/plantilla/{$item->id}/appointments/past";
        $past = ['employee_id' => $this->employee()->id, 'step' => 1, 'status' => 'permanent', 'nature' => 'original', 'date_from' => '2020-01-01', 'date_to' => '2020-12-31', 'end_reason' => 'Promotion'];

        // Someone held the item then.
        $this->actingAs($hr)->post($url, [...$past, 'date_to' => '2024-03-01'])->assertSessionHasErrors('date_from');
        // It has to be over already.
        $this->actingAs($hr)->post($url, [...$past, 'date_to' => '2026-06-15'])->assertSessionHasErrors('date_to');
        $this->actingAs($hr)->post($url, [...$past, 'date_to' => '2019-12-31'])->assertSessionHasErrors('date_to');
        $this->actingAs($hr)->post($url, [...$past, 'end_reason' => null])->assertSessionHasErrors('end_reason');

        // The person's other period (on another item) runs into it.
        $other = $this->item(['item_number' => 'CSCB-AO2-1']);
        $mine = $this->employee();
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$other->id}/appointments", $this->appointment($mine, ['date_from' => '2020-06-01']));
        $this->actingAs($hr)->post($url, [...$past, 'employee_id' => $mine->id])->assertSessionHasErrors('date_from');

        $this->assertSame(1, PlantillaAppointment::query()->where('plantilla_item_id', $item->id)->count());
    }

    public function test_a_past_period_is_never_recorded_for_yourself_or_without_manage(): void
    {
        $hr = $this->hr();
        $own = Employee::factory()->for($hr)->create();
        $item = $this->item();
        $past = ['employee_id' => $own->id, 'step' => 1, 'status' => 'permanent', 'nature' => 'original', 'date_from' => '2020-01-01', 'date_to' => '2020-12-31', 'end_reason' => 'Promotion'];

        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments/past", $past)->assertForbidden();
        $this->actingAs($this->userWith(['plantilla.view']))->post("/admin/hr/plantilla/{$item->id}/appointments/past", [...$past, 'employee_id' => $this->employee()->id])->assertForbidden();
    }

    public function test_inactive_accounts_are_never_offered_or_accepted_for_an_item(): void
    {
        $hr = $this->hr();
        $item = $this->item();
        $active = $this->employee();
        $inactive = Employee::factory()->for(User::factory()->inactive())->create();

        $this->actingAs($hr)->get("/admin/hr/plantilla/{$item->id}")->assertInertia(fn (Assert $page) => $page
            ->where('pastEmployees', [['value' => $active->id, 'label' => $active->user->name]])
            ->where('appointForm.employees', [['value' => $active->id, 'label' => $active->user->name]]));

        $past = ['employee_id' => $inactive->id, 'step' => 1, 'status' => 'permanent', 'nature' => 'original', 'date_from' => '2020-01-01', 'date_to' => '2020-12-31', 'end_reason' => 'Promotion'];
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments/past", $past)->assertSessionHasErrors('employee_id');
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($inactive))->assertSessionHasErrors('employee_id');
        $this->assertSame(0, PlantillaAppointment::query()->count());
    }

    public function test_only_a_vacant_item_can_be_abolished_and_it_can_be_restored(): void
    {
        $hr = $this->hr();
        $item = $this->item();
        $this->actingAs($hr)->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($this->employee()));

        $this->actingAs($hr)->patch("/admin/hr/plantilla/{$item->id}/abolish", ['abolished_on' => '2026-06-30'])->assertSessionHasErrors('abolished_on');

        $vacant = $this->item(['item_number' => 'CSCB-AO4-2']);
        $this->actingAs($hr)->patch("/admin/hr/plantilla/{$vacant->id}/abolish", ['abolished_on' => '2026-06-30', 'abolition_authority' => 'DBM letter'])
            ->assertSessionHasNoErrors();
        $this->assertTrue($vacant->fresh()->isAbolished());

        $this->actingAs($hr)->post("/admin/hr/plantilla/{$vacant->id}/appointments", $this->appointment($this->employee()))->assertSessionHasErrors('employee_id');

        $this->actingAs($hr)->patch("/admin/hr/plantilla/{$vacant->id}/restore")->assertSessionHasNoErrors();
        $this->assertFalse($vacant->fresh()->isAbolished());
    }

    public function test_hr_never_appoints_themself(): void
    {
        $hr = $this->hr();
        $own = Employee::factory()->for($hr)->create();

        $this->actingAs($hr)->post("/admin/hr/plantilla/{$this->item()->id}/appointments", $this->appointment($own))->assertForbidden();
    }

    public function test_the_correct_override_fixes_a_wrong_step_on_your_own_record_only_as_a_correction(): void
    {
        $item = $this->item();
        $this->actingAs($this->hr())->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($own = $this->employee(), ['step' => 1]));
        $appointment = PlantillaAppointment::query()->sole();
        $fix = ['step' => 4, 'status' => 'permanent', 'nature' => 'original', 'date_from' => '2026-02-01'];
        $url = "/admin/hr/plantilla/{$item->id}/appointments/{$appointment->id}";

        // plantilla.manage alone: never your own.
        $hr = $own->user;
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'plantilla.manage'], ['display_name' => 'plantilla.manage']));
        $hr->roles()->attach($role);
        $this->actingAs($hr)->put($url, $fix)->assertForbidden();

        // With the override: the correction goes through, flagged in the audit log…
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'plantilla.correct'], ['display_name' => 'plantilla.correct']));
        $hr->unsetRelation('activeRoles');
        PermissionCache::flush();
        $this->actingAs($hr)->put($url, $fix)->assertSessionHasNoErrors();
        $this->assertSame(4, $appointment->fresh()->step);
        $this->assertDatabaseHas('audit_logs', ['event' => 'plantilla_appointment.corrected', 'actor_id' => $hr->id, 'description' => "Corrected their own {$appointment->fresh()->label}"]);

        // …but it never lets them record their own step increment.
        $this->actingAs($hr)->post("{$url}/step-increment", ['step' => 5, 'date_from' => '2026-06-01'])->assertForbidden();
    }

    public function test_only_plantilla_statuses_are_accepted(): void
    {
        $this->actingAs($this->hr())->post("/admin/hr/plantilla/{$this->item()->id}/appointments", $this->appointment($this->employee(), ['status' => 'job_order']))
            ->assertSessionHasErrors('status');
    }

    public function test_salary_schedules_are_entered_by_hr_and_the_one_in_force_prices_the_plantilla(): void
    {
        $hr = $this->hr();

        $this->actingAs($hr)->post('/admin/hr/salary-schedules', $this->scheduleData())->assertSessionHasNoErrors();
        $old = SalarySchedule::query()->sole();
        $this->actingAs($hr)->put("/admin/hr/salary-schedules/{$old->id}", [
            ...$this->scheduleData(),
            'rates' => [15 => [1 => '30000', 2 => '30500', 3 => null], 99 => [1 => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, $old->rates()->count());

        // A later schedule takes over from its effective date, starting as a copy.
        $this->actingAs($hr)->post('/admin/hr/salary-schedules', [...$this->scheduleData(), 'name' => 'Fourth tranche', 'effective_date' => '2027-01-01', 'copy_from' => $old->id])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, SalarySchedule::query()->where('name', 'Fourth tranche')->sole()->rates()->count());

        $this->actingAs($hr)->get('/admin/hr/salary-schedules')->assertInertia(fn (Assert $page) => $page
            ->component('Admin/HR/SalarySchedules/Index')
            ->has('schedules', 2)
            ->where('schedules.1.in_force', true)
            ->where('selectedId', $old->id)
            ->where('grid.15.2', 30500)
            ->where('grid.15.3', null));

        $this->assertDatabaseHas('audit_logs', ['event' => 'salary_schedule.saved']);
    }

    public function test_the_employee_page_shows_the_items_held_to_plantilla_viewers_and_the_employee(): void
    {
        $item = $this->item();
        $employee = $this->employee();
        $this->actingAs($this->hr())->post("/admin/hr/plantilla/{$item->id}/appointments", $this->appointment($employee));

        $this->actingAs($this->userWith(['employees.view', 'plantilla.view']))->get("/admin/hr/employees/{$employee->id}")
            ->assertInertia(fn (Assert $page) => $page->where('plantilla.0.item_number', 'CSCB-AO4-1'));

        $this->actingAs($this->userWith(['employees.view']))->get("/admin/hr/employees/{$employee->id}")
            ->assertInertia(fn (Assert $page) => $page->where('plantilla', null));

        $this->actingAs($employee->user)->get('/my/employee-record')
            ->assertInertia(fn (Assert $page) => $page->where('plantilla.0.current', true));
    }

    private function schedule(): SalarySchedule
    {
        $schedule = SalarySchedule::query()->create(['name' => 'Third tranche, 2026', 'reference' => 'NBC No. 601', 'effective_date' => '2026-01-01']);
        $schedule->rates()->createMany([
            ['salary_grade' => 15, 'step' => 1, 'monthly_salary' => 30000],
            ['salary_grade' => 15, 'step' => 2, 'monthly_salary' => 30500],
        ]);

        return $schedule;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function item(array $overrides = []): PlantillaItem
    {
        return PlantillaItem::query()->create([...$this->itemData(), ...$overrides]);
    }

    /**
     * @return array<string, mixed>
     */
    private function itemData(): array
    {
        return ['item_number' => 'CSCB-AO4-1', 'position_title' => 'Administrative Officer IV', 'salary_grade' => 15, 'level' => 'second', 'organizational_unit_id' => $this->hrd->id];
    }

    /**
     * @return array<string, mixed>
     */
    private function scheduleData(): array
    {
        return ['name' => 'Third tranche, 2026', 'reference' => 'NBC No. 601', 'effective_date' => '2026-01-01'];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function appointment(Employee $employee, array $overrides = []): array
    {
        return ['employee_id' => $employee->id, 'step' => 1, 'status' => 'permanent', 'nature' => 'original', 'date_from' => '2026-02-01', ...$overrides];
    }

    private function employee(): Employee
    {
        return Employee::factory()->create();
    }

    private function hr(): User
    {
        return $this->userWith(['employees.view', 'plantilla.manage']);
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
