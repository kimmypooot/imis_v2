<?php

namespace Tests\Feature\HR;

use App\Enums\EmploymentStatus;
use App\Enums\LedgerEntryKind;
use App\Models\CtoCertificate;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\HR\Leave\CtoCertificates;
use App\Support\HR\Leave\LeaveCredits;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CtoCertificatesTest extends TestCase
{
    use RefreshDatabase;

    private Employee $employee;

    private LeaveType $cto;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-01 09:00:00');
        $this->seed(LeaveTypeSeeder::class);
        $this->cto = LeaveType::query()->where('code', 'CTO')->sole();
        $this->employee = Employee::factory()->create(['employment_status' => EmploymentStatus::Permanent, 'original_appointment_date' => '2015-01-05']);
    }

    public function test_hr_credits_the_hours_on_a_certificate_as_days_on_the_card(): void
    {
        $this->actingAs($this->hr())->post("/admin/hr/employees/{$this->employee->id}/leave/cto", [
            'hours' => 12, 'minutes' => 3, 'issued_on' => '2026-05-01', 'valid_until' => '2026-12-31',
        ])->assertSessionHasNoErrors();

        $this->assertSame(1.506, app(LeaveCredits::class)->balance($this->employee, $this->cto));
        $row = app(CtoCertificates::class)->rows($this->employee)[0];
        $this->assertSame('12 hrs 3 mins', $row['credited']);
        $this->assertSame('valid', $row['status']);
    }

    public function test_the_certificate_must_end_after_it_starts_and_have_hours(): void
    {
        $this->actingAs($this->hr())->post("/admin/hr/employees/{$this->employee->id}/leave/cto", [
            'hours' => 0, 'minutes' => 0, 'issued_on' => '2026-05-01', 'valid_until' => '2026-12-31',
        ])->assertSessionHasErrors('hours');
        $this->actingAs($this->hr())->post("/admin/hr/employees/{$this->employee->id}/leave/cto", [
            'hours' => 8, 'minutes' => 0, 'issued_on' => '2026-05-01', 'valid_until' => '2026-04-01',
        ])->assertSessionHasErrors('valid_until');
    }

    public function test_the_unused_part_lapses_when_the_certificate_expires_and_credits_used_count_against_the_earliest_expiring_first(): void
    {
        $credits = app(LeaveCredits::class);
        $certificates = app(CtoCertificates::class);
        $hr = $this->hr();
        $certificates->record($this->employee, ['hours' => 8, 'minutes' => 0, 'issued_on' => '2026-01-05', 'valid_until' => '2026-05-31'], $hr);
        $certificates->record($this->employee, ['hours' => 16, 'minutes' => 0, 'issued_on' => '2026-03-02', 'valid_until' => '2026-12-31'], $hr);
        $credits->deductLeave($this->employee, $this->cto, 0.5, today()->subDays(20), 'CTO taken', $hr);

        $result = $certificates->lapseExpired();

        $this->assertSame(['certificates' => 1, 'days' => 0.5], $result);
        $this->assertSame(2.0, $credits->balance($this->employee, $this->cto));
        $this->assertSame(1, $this->employee->leaveLedger()->where('kind', LedgerEntryKind::Lapse)->count());
        $this->assertSame(['certificates' => 0, 'days' => 0.0], $certificates->lapseExpired());
    }

    public function test_cto_is_only_shown_to_those_with_credits(): void
    {
        $credits = app(LeaveCredits::class);
        $this->assertNotContains($this->cto->id, $credits->shownTypeIds($this->employee, $credits->creditTypes()));

        app(CtoCertificates::class)->record($this->employee, ['hours' => 8, 'minutes' => 0, 'issued_on' => '2026-05-01', 'valid_until' => '2026-12-31'], $this->hr());
        $this->assertContains($this->cto->id, $credits->shownTypeIds($this->employee, $credits->creditTypes()));
    }

    public function test_the_employee_sees_only_the_count_and_the_soonest_expiry(): void
    {
        $certificates = app(CtoCertificates::class);
        $this->assertNull($certificates->summary($this->employee));

        $certificates->record($this->employee, ['hours' => 12, 'minutes' => 0, 'issued_on' => '2026-05-01', 'valid_until' => '2026-12-31'], $this->hr());
        $certificates->record($this->employee, ['hours' => 4, 'minutes' => 0, 'issued_on' => '2026-05-02', 'valid_until' => '2026-09-30'], $this->hr());

        $this->actingAs($this->employee->user)->get('/my/leave')->assertInertia(fn ($page) => $page
            ->where('cto.remaining', '16 hrs')->where('cto.expires_on', '2026-09-30')->missing('cto.certificates'));
    }

    public function test_hr_encode_many_certificates_at_once_and_a_bad_row_saves_none(): void
    {
        $other = Employee::factory()->create(['employment_status' => EmploymentStatus::Permanent]);
        $hr = $this->hr();
        $batch = ['issued_on' => '2026-05-01', 'valid_until' => '2026-12-31'];

        $this->actingAs($hr)->post('/admin/hr/leave/cto', [...$batch, 'rows' => [
            ['employee_id' => $this->employee->id, 'hours' => 8, 'minutes' => 0],
            ['employee_id' => $other->id, 'hours' => 0, 'minutes' => 0],
        ]])->assertSessionHasErrors('rows.1.hours');
        $this->assertSame(0, CtoCertificate::query()->count());

        $this->post('/admin/hr/leave/cto', [...$batch, 'rows' => [
            ['employee_id' => $this->employee->id, 'hours' => 8, 'minutes' => 0],
            ['employee_id' => $other->id, 'hours' => 4, 'minutes' => 30],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(2, CtoCertificate::query()->count());
        $this->assertSame(0.563, app(LeaveCredits::class)->balance($other, $this->cto));
        $this->get('/admin/hr/leave/cto')->assertInertia(fn ($page) => $page->component('Admin/HR/Leave/Cto')->has('certificates', 2));
    }

    public function test_hr_can_void_a_certificate_from_the_list_but_not_once_it_is_used(): void
    {
        $certificates = app(CtoCertificates::class);
        $hr = $this->hr();
        $first = $certificates->record($this->employee, ['hours' => 8, 'minutes' => 0, 'issued_on' => '2026-05-01', 'valid_until' => '2026-12-31'], $hr);

        $this->actingAs($hr)->post("/admin/hr/employees/{$this->employee->id}/leave/cto/{$first->id}/void", ['reason' => 'Typed twice'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, app(LeaveCredits::class)->balance($this->employee, $this->cto));

        $second = $certificates->record($this->employee, ['hours' => 8, 'minutes' => 0, 'issued_on' => '2026-05-02', 'valid_until' => '2026-12-31'], $hr);
        app(LeaveCredits::class)->deductLeave($this->employee, $this->cto, 1.0, today(), 'CTO taken', $hr);

        $this->post("/admin/hr/employees/{$this->employee->id}/leave/cto/{$second->id}/void", ['reason' => 'Late'])->assertSessionHasErrors('reason');
    }

    private function hr(): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'leave.manage'], ['display_name' => 'leave.manage']));
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'leave.card_edit'], ['display_name' => 'leave.card_edit']));
        $user->roles()->attach($role);

        return $user;
    }
}
