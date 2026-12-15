<?php

namespace Tests\Feature\HR;

use App\Models\Employee;
use App\Models\OrganizationalUnit;
use App\Models\PayrollRun;
use App\Models\Permission;
use App\Models\PlantillaAppointment;
use App\Models\PlantillaItem;
use App\Models\Role;
use App\Models\SalarySchedule;
use App\Models\User;
use App\Support\HR\Payroll\Payrolls;
use Database\Seeders\PayComponentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * A salary differential: a promotion that took effect before it was paid adds
 * the difference in basic pay (and the percent deductions that follow it) to
 * the months already paid, in a payroll of its own. Amounts are made up.
 */
class SalaryDifferentialTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationalUnit $hrd;

    private User $hr;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-10 09:00:00');
        $this->hrd = OrganizationalUnit::factory()->create(['name' => 'Human Resource Division', 'short_name' => 'HRD', 'code' => 'HRD']);
        $this->seed(PayComponentSeeder::class);
        $schedule = SalarySchedule::query()->create(['name' => 'Test schedule', 'reference' => 'Test', 'effective_date' => '2026-01-01']);
        $schedule->rates()->createMany([
            ['salary_grade' => 15, 'step' => 1, 'monthly_salary' => 30000],
            ['salary_grade' => 24, 'step' => 1, 'monthly_salary' => 110000],
        ]);
        $this->hr = $this->userWith(['payroll.view', 'payroll.manage']);
    }

    public function test_a_retroactive_promotion_pays_the_difference_in_basic_and_the_percent_deductions(): void
    {
        [$employee] = $this->promotedOn('2026-09-16');

        $run = $this->postDifferential($employee, '2026-09', '2026-10');
        $entry = $run->entries()->sole();

        $this->assertTrue($run->isDifferential());
        // September: 15 days at 30,000 and 15 at 110,000 = 70,000 due, 30,000 paid; October: 110,000 due, 30,000 paid.
        $this->assertSame(120000.0, (float) $entry->basic_salary);
        $this->assertEquals([40000.0, 80000.0], array_column($entry->differential['months'], 'difference'));
        $this->assertSame([
            ['GSIS Personal Share (differential)', 10800.0], // 9% of the 120,000 more
            ['PhilHealth (differential)', 2750.0],           // 2.5% of 40,000 more in September, 70,000 more in October (capped at 100,000)
        ], $entry->lines->map(fn ($line) => [$line->label, (float) $line->amount])->all());
        $this->assertSame(120000.0, (float) $entry->gross_pay, 'PERA was given each month, so it is not paid again');
        $this->assertSame(13550.0, (float) $entry->total_deductions);
        $this->assertSame(106450.0, (float) $entry->net_pay);
    }

    public function test_the_form_knows_when_each_employee_was_promoted_and_ignores_the_unpromoted(): void
    {
        [$promoted] = $this->promotedOn('2026-09-16');
        $steady = Employee::factory()->create();
        $this->appoint($steady, 15, '2025-01-01');

        $this->actingAs($this->hr)->get('/admin/hr/payroll/differentials/create')->assertOk()
            ->assertInertia(fn ($page) => $page->where('promotions', [$promoted->id => ['date' => '2026-09-16', 'month' => '2026-09']])
                ->where('lastPaidMonth', '2026-10'));
    }

    public function test_the_same_months_cannot_be_paid_twice_and_months_never_paid_are_refused(): void
    {
        [$employee] = $this->promotedOn('2026-09-16');
        $this->postDifferential($employee, '2026-09', '2026-10');

        $this->actingAs($this->hr)->post('/admin/hr/payroll/differentials', ['release_month' => '2026-12', 'rows' => [['employee_id' => $employee->id, 'from' => '2026-10', 'to' => '2026-10']]])
            ->assertSessionHasErrors('rows');
        $this->actingAs($this->hr)->post('/admin/hr/payroll/differentials', ['release_month' => '2026-12', 'rows' => [['employee_id' => $employee->id, 'from' => '2026-07', 'to' => '2026-07']]])
            ->assertSessionHasErrors('rows');
        $this->assertSame(1, PayrollRun::query()->where('kind', 'differential')->count());
    }

    public function test_it_goes_through_accounting_beside_the_months_regular_payroll_and_cannot_be_regenerated(): void
    {
        [$employee] = $this->promotedOn('2026-09-16');
        $run = $this->postDifferential($employee, '2026-09', '2026-10');
        $payrolls = app(Payrolls::class);

        $regular = $payrolls->create('2026-12', null, $this->hr);
        $this->assertNotSame($run->id, $regular->id, 'the month holds both');
        $this->assertSame('regular', $regular->kind);
        $this->assertSame('December 2026 salary differential', $run->period);

        try {
            $payrolls->generate($run);
            $this->fail('A differential payroll should not regenerate.');
        } catch (ValidationException) {
            $this->assertSame(120000.0, (float) $run->entries()->sole()->basic_salary);
        }

        $payrolls->submitToAccounting($run, $this->hr);
        $payrolls->returnToHrd($run, $this->hr);
        $payrolls->finalize($run, $this->hr);
        $this->assertTrue($run->fresh()->isFinalized());
    }

    public function test_only_payroll_managers_make_one_and_never_for_themselves(): void
    {
        [$employee] = $this->promotedOn('2026-09-16');
        $payload = ['release_month' => '2026-12', 'rows' => [['employee_id' => $employee->id, 'from' => '2026-09', 'to' => '2026-10']]];

        $this->actingAs($this->userWith(['payroll.view']))->post('/admin/hr/payroll/differentials', $payload)->assertForbidden();
        $this->actingAs($this->userWith([]))->get('/admin/hr/payroll/differentials/create')->assertForbidden();

        $employee->user->forceFill([])->save();
        $this->actingAs($employee->user)->post('/admin/hr/payroll/differentials', $payload)->assertForbidden();

        $own = $this->userWith(['payroll.view', 'payroll.manage']);
        $ownEmployee = Employee::factory()->create(['user_id' => $own->id]);
        $this->appoint($ownEmployee, 15, '2020-01-01');
        $this->actingAs($own)->post('/admin/hr/payroll/differentials', ['release_month' => '2026-12', 'rows' => [['employee_id' => $ownEmployee->id, 'from' => '2026-09', 'to' => '2026-09']]])
            ->assertSessionHasErrors('rows');
    }

    /**
     * An employee paid at grade 15 through October, then promoted to grade 24 as of the date.
     *
     * @return array{0: Employee}
     */
    private function promotedOn(string $date): array
    {
        $employee = Employee::factory()->create();
        $this->appoint($employee, 15, '2020-01-01');

        $payrolls = app(Payrolls::class);
        foreach (['2026-09', '2026-10'] as $month) {
            $run = $payrolls->create($month, null, $this->hr);
            $payrolls->submitToAccounting($run, $this->hr);
            $payrolls->returnToHrd($run, $this->hr);
            $payrolls->finalize($run, $this->hr);
        }

        $old = PlantillaAppointment::query()->where('employee_id', $employee->id)->sole();
        $old->forceFill(['date_to' => date('Y-m-d', strtotime($date.' -1 day'))])->save();
        $this->appoint($employee, 24, $date);

        return [$employee];
    }

    private function postDifferential(Employee $employee, string $from, string $to): PayrollRun
    {
        $this->actingAs($this->hr)->post('/admin/hr/payroll/differentials', ['release_month' => '2026-12', 'rows' => [['employee_id' => $employee->id, 'from' => $from, 'to' => $to]]])
            ->assertSessionHasNoErrors();

        return PayrollRun::query()->where('kind', 'differential')->latest('id')->firstOrFail();
    }

    private function appoint(Employee $employee, int $grade, string $from): void
    {
        $item = PlantillaItem::query()->create(['position_title' => "Position SG{$grade}", 'salary_grade' => $grade, 'organizational_unit_id' => $this->hrd->id]);
        (new PlantillaAppointment(['step' => 1, 'status' => 'permanent', 'nature' => 'original', 'date_from' => $from]))
            ->forceFill(['plantilla_item_id' => $item->id, 'employee_id' => $employee->id])->save();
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
