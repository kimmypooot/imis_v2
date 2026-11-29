<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SlowRequest;
use App\Models\User;
use App\Support\System\HealthChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * System Health → Slow pages (RecordSlowRequests) and the check for
 * queued jobs left waiting.
 */
class SlowPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_slow_request_is_recorded_by_its_route_pattern_only(): void
    {
        $viewer = $this->userWith(['settings.view']);

        // Off (as in the rest of the suite): nothing is recorded.
        $this->actingAs($viewer)->get('/admin/system-health?probe=secret')->assertOk();
        $this->assertDatabaseCount('slow_requests', 0);

        // Any query counts as "too many": the request is recorded.
        config(['performance.record_slow_requests' => true, 'performance.slow_request_queries' => 0]);
        $this->actingAs($viewer)->get('/admin/system-health?probe=secret')->assertOk();

        $row = SlowRequest::query()->sole();
        $this->assertSame('GET', $row->method);
        $this->assertSame('admin/system-health', $row->route);
        $this->assertGreaterThan(0, $row->queries);
        // Who opened it and the query string are never kept.
        $this->assertSame(['id', 'method', 'route', 'duration_ms', 'queries', 'created_at'], array_keys($row->getAttributes()));
    }

    public function test_a_quick_request_is_not_recorded(): void
    {
        config(['performance.record_slow_requests' => true]);

        $this->actingAs($this->userWith(['settings.view']))->get('/admin/system-health')->assertOk();

        $this->assertDatabaseCount('slow_requests', 0);
    }

    public function test_system_health_lists_slow_pages_and_flags_a_very_slow_one(): void
    {
        SlowRequest::query()->create(['method' => 'GET', 'route' => 'admin/hr/leave/tardiness', 'duration_ms' => 1500, 'queries' => 40]);
        $this->assertSame('ok', $this->check('Slow pages')['status']);

        SlowRequest::query()->create(['method' => 'GET', 'route' => 'admin/hr/leave/tardiness', 'duration_ms' => 6200, 'queries' => 90]);
        SlowRequest::query()->create(['method' => 'GET', 'route' => 'admin/users', 'duration_ms' => 1100, 'queries' => 120]);
        $this->assertSame('warn', $this->check('Slow pages')['status']);

        $this->actingAs($this->userWith(['settings.view']))->get('/admin/system-health')->assertInertia(fn (Assert $page) => $page
            ->has('slowPages', 2)
            ->where('slowPages.0.route', '/admin/hr/leave/tardiness')
            ->where('slowPages.0.count', 2)
            ->where('slowPages.0.max_ms', 6200)
            ->where('slowPages.0.avg_ms', 3850)
            ->where('slowPages.1.max_queries', 120));

        // A day later the very slow one no longer raises a warning.
        $this->travel(25)->hours();
        $this->assertSame('ok', $this->check('Slow pages')['status']);
    }

    public function test_records_older_than_thirty_days_are_pruned(): void
    {
        SlowRequest::query()->create(['method' => 'GET', 'route' => 'old', 'duration_ms' => 1500, 'queries' => 1]);
        $this->travel(31)->days();
        SlowRequest::query()->create(['method' => 'GET', 'route' => 'new', 'duration_ms' => 1500, 'queries' => 1]);

        $this->artisan('model:prune', ['--model' => [SlowRequest::class]])->assertSuccessful();

        $this->assertSame(['new'], SlowRequest::query()->pluck('route')->all());
    }

    public function test_jobs_left_waiting_mean_the_queue_worker_needs_a_look(): void
    {
        config(['queue.default' => 'database']);
        $this->assertSame('ok', $this->check('Waiting background jobs')['status']);

        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->getTimestamp(), 'created_at' => now()->getTimestamp()]);
        $this->assertSame('ok', $this->check('Waiting background jobs')['status']);

        $this->travel(20)->minutes();
        $check = $this->check('Waiting background jobs');
        $this->assertSame('warn', $check['status']);
        $this->assertStringContainsString('1 waiting', $check['detail']);
    }

    /**
     * @return array{group: string, label: string, status: string, detail: string}
     */
    private function check(string $label): array
    {
        return collect(app(HealthChecks::class)->run())->firstWhere('label', $label);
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
