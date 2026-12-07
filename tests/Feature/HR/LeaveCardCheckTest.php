<?php

namespace Tests\Feature\HR;

use App\Models\Employee;
use App\Models\LeaveCardMonth;
use App\Models\Permission;
use App\Models\Role;
use App\Support\HR\Leave\LeaveCardChecks;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeaveCardCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_names_the_person_the_month_and_why(): void
    {
        $this->seed(LeaveTypeSeeder::class);
        $employee = Employee::factory()->create();
        $month = fn (int $number, array $figures) => LeaveCardMonth::query()->create(['employee_id' => $employee->id, 'year' => 2026, 'month' => $number] + $figures);
        $month(0, ['vl_balance' => 10]);
        // The half day used was never subtracted.
        $month(1, ['vl_earned' => 1.25, 'vl_used' => 0.5, 'vl_balance' => 11.25]);

        $problems = app(LeaveCardChecks::class)->problems();

        $chain = $problems->firstWhere('kind', 'card');
        $this->assertSame($employee->user->name, $chain['name']);
        $this->assertSame('2026-01', $chain['period']);
        $this->assertSame(10.75, $chain['expected']);
        $this->assertStringContainsString('not subtracted', $chain['why']);
        // The ledger has nothing, so the card's last balance differs from it too.
        $this->assertSame(11.25, $problems->firstWhere('kind', 'ledger')['difference']);
    }

    public function test_it_flags_more_earned_than_the_monthly_rate_but_not_less(): void
    {
        $this->seed(LeaveTypeSeeder::class);
        LeaveCardMonth::query()->create(['employee_id' => Employee::factory()->create()->id, 'year' => 2026, 'month' => 7, 'vl_earned' => 0.5, 'sl_earned' => 2.25]);

        $problems = app(LeaveCardChecks::class)->problems();

        $this->assertSame(['Sick Leave'], $problems->where('kind', 'earned')->pluck('type')->all());
        $this->assertSame(1.0, $problems->first()['difference']);
    }

    public function test_only_leave_staff_can_open_it(): void
    {
        $this->actingAs(Employee::factory()->create()->user)->get('/admin/hr/leave/check')->assertForbidden();
    }

    public function test_leave_staff_can_open_it(): void
    {
        $role = Role::factory()->create();
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'leave.view'], ['display_name' => 'leave.view']));
        $user = Employee::factory()->create()->user;
        $user->roles()->attach($role);

        $this->actingAs($user)->get('/admin/hr/leave/check')->assertOk();
    }
}
