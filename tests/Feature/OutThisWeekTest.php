<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use App\Models\OrganizationalUnit;
use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The dashboard's "Out this week": colleagues in the person's own division on
 * approved leave in the next 7 days, by name and dates only.
 */
class OutThisWeekTest extends TestCase
{
    use RefreshDatabase;

    private OrganizationalUnit $division;

    private Employee $me;

    protected function setUp(): void
    {
        parent::setUp();

        // A Monday.
        $this->travelTo('2026-06-01 09:00:00');
        $this->seed(LeaveTypeSeeder::class);
        $this->division = OrganizationalUnit::factory()->create();
        $this->me = $this->employee($this->division, 'Me Myself');
    }

    public function test_it_lists_division_colleagues_on_approved_leave_without_the_type_or_reason(): void
    {
        $ana = $this->employee($this->division, 'Ana Cruz');
        $this->file($ana, 'SL', '2026-06-02', '2026-06-04', 'approved');

        $this->actingAs($this->me->user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->has('outThisWeek.items', 1)
            ->where('outThisWeek.items.0.name', 'Ana Cruz')
            ->where('outThisWeek.items.0.from', '2026-06-02')
            ->where('outThisWeek.items.0.to', '2026-06-04')
            ->where('outThisWeek.items.0.today', false)
            // Nothing about what the leave is.
            ->where('outThisWeek.items.0', fn ($item) => array_keys(collect($item)->all()) === ['name', 'photo_url', 'from', 'to', 'today', 'half_day'])));
    }

    public function test_it_leaves_out_other_divisions_pending_leave_my_own_and_what_is_past_the_week(): void
    {
        $other = OrganizationalUnit::factory()->create();
        $this->file($this->employee($other, 'Elsewhere Person'), 'VL', '2026-06-02', '2026-06-03', 'approved');
        $this->file($this->employee($this->division, 'Pending Person'), 'VL', '2026-06-02', '2026-06-03', 'for_review');
        $this->file($this->me, 'VL', '2026-06-02', '2026-06-03', 'approved');
        $this->file($this->employee($this->division, 'Later Person'), 'VL', '2026-06-15', '2026-06-16', 'approved');
        $this->file($this->employee($this->division, 'Earlier Person'), 'VL', '2026-05-25', '2026-05-27', 'approved');

        $this->assertSame([], $this->items());
    }

    public function test_it_marks_who_is_out_today_and_clips_leave_to_the_week(): void
    {
        $this->file($this->employee($this->division, 'Today Person'), 'VL', '2026-05-29', '2026-06-03', 'approved');

        $item = $this->items()[0];

        $this->assertTrue($item['today']);
        $this->assertSame('2026-06-01', $item['from']);
        $this->assertSame('2026-06-03', $item['to']);
    }

    public function test_it_reads_a_week_that_crosses_into_the_next_month(): void
    {
        $this->travelTo('2026-06-29 09:00:00');
        Holiday::query()->create(['date' => '2026-07-02', 'name' => 'Test holiday', 'type' => 'regular']);
        $this->file($this->employee($this->division, 'Across Months'), 'VL', '2026-06-30', '2026-07-03', 'approved');

        $item = $this->items()[0];

        $this->assertSame('2026-06-30', $item['from']);
        $this->assertSame('2026-07-03', $item['to']);
    }

    public function test_someone_without_a_division_gets_nothing(): void
    {
        $this->me->user->update(['organizational_unit_id' => null]);
        $this->file($this->employee($this->division, 'Ana Cruz'), 'VL', '2026-06-02', '2026-06-03', 'approved');

        $this->actingAs($this->me->user->fresh())->get('/dashboard')->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->where('outThisWeek', null)));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function items(): array
    {
        $items = null;

        $this->actingAs($this->me->user->fresh())->get('/dashboard')->assertInertia(function (Assert $page) use (&$items) {
            $page->loadDeferredProps(function (Assert $reload) use (&$items) {
                $items = $reload->toArray()['props']['outThisWeek']['items'] ?? null;
            });
        });

        return $items;
    }

    private function employee(OrganizationalUnit $unit, string $name): Employee
    {
        $employee = Employee::factory()->create();
        $employee->user->update(['organizational_unit_id' => $unit->id, 'name' => $name]);

        return $employee->fresh('user');
    }

    private function file(Employee $employee, string $code, string $from, string $to, string $status): LeaveApplication
    {
        return LeaveApplication::query()->create([
            'employee_id' => $employee->id,
            'leave_type_id' => LeaveType::query()->where('code', $code)->sole()->id,
            'date_from' => $from,
            'date_to' => $to,
            'days' => 1,
            'status' => $status,
        ]);
    }
}
