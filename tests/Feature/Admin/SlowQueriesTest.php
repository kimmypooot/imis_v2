<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SlowQuery;
use App\Models\User;
use App\Support\System\HealthChecks;
use App\Support\System\SlowQueryRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * System Health → Slow queries (SlowQueryRecorder), failed background
 * jobs and the period picker.
 */
class SlowQueriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_slow_query_is_recorded_without_its_values(): void
    {
        // Any query counts as slow.
        config(['performance.record_slow_queries' => true, 'performance.slow_query_ms' => 0]);
        app(SlowQueryRecorder::class)->register();

        DB::select("select id from users where username = 'jdelacruz' and email = ? and id in (12, 13, 14)", ['juan@example.com']);

        $row = SlowQuery::query()->where('sql', 'like', 'select id from users%')->sole();
        $this->assertSame('select id from users where username = ? and email = ? and id in (?, …)', $row->sql);
        $this->assertSame(sha1($row->sql), $row->sql_hash);
        $this->assertStringStartsWith('tests/Feature/Admin/SlowQueriesTest.php:', $row->location);
        $this->assertStringNotContainsString('jdelacruz', $row->toJson());
        $this->assertStringNotContainsString('juan@example.com', $row->toJson());
    }

    public function test_nothing_is_recorded_while_switched_off_or_under_the_threshold(): void
    {
        config(['performance.record_slow_queries' => false, 'performance.slow_query_ms' => 0]);
        app(SlowQueryRecorder::class)->register();
        DB::select('select 1');

        config(['performance.record_slow_queries' => true, 'performance.slow_query_ms' => 60_000]);
        app(SlowQueryRecorder::class)->register();
        DB::select('select 2');

        $this->assertDatabaseCount('slow_queries', 0);
    }

    public function test_system_health_lists_slow_queries_failed_jobs_and_the_chosen_period(): void
    {
        $this->slowQuery('select * from leave_applications where status = ?', 'app/Support/Leave/LeaveQueue.php:40', 700);
        $this->slowQuery('select * from leave_applications where status = ?', 'app/Support/Leave/LeaveQueue.php:40', 2500);
        $this->slowQuery('select * from users', 'app/Http/Controllers/Admin/UserController.php:30', 900);
        $this->travel(3)->days();
        $this->slowQuery('select * from employees', 'app/Support/Hr/Roster.php:12', 600);

        DB::table('failed_jobs')->insert([
            'uuid' => 'a1', 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Notifications\\LeaveFiled']),
            'exception' => "Symfony\\Component\\Mailer\\Exception\\TransportException: Connection refused\n#0 trace",
            'failed_at' => now(),
        ]);

        $viewer = $this->userWith(['settings.view']);

        $this->actingAs($viewer)->get('/admin/system-health')->assertInertia(fn (Assert $page) => $page
            ->where('days', 7)
            ->where('slowCounts.queries', 4)
            ->has('slowQueries', 3)
            ->where('slowQueries.0.sql', 'select * from leave_applications where status = ?')
            ->where('slowQueries.0.count', 2)
            ->where('slowQueries.0.avg_ms', 1600)
            ->where('slowQueries.0.max_ms', 2500)
            ->where('failedJobs.total', 1)
            ->where('failedJobs.latest.0.job', 'LeaveFiled')
            ->where('failedJobs.latest.0.error', 'Symfony\\Component\\Mailer\\Exception\\TransportException: Connection refused')
            ->has('environment'));

        $this->actingAs($viewer)->get('/admin/system-health?days=1')->assertInertia(fn (Assert $page) => $page
            ->where('days', 1)
            ->where('slowCounts.queries', 1)
            ->where('slowQueries.0.location', 'app/Support/Hr/Roster.php:12'));

        // Anything else falls back to 7 days.
        $this->actingAs($viewer)->get('/admin/system-health?days=365')->assertInertia(fn (Assert $page) => $page->where('days', 7));
    }

    public function test_a_very_slow_query_in_the_last_day_raises_a_warning(): void
    {
        $this->slowQuery('select * from users', null, 800);
        $this->assertSame('ok', $this->check()['status']);

        $this->slowQuery('select * from users', null, 2400);
        $this->assertSame('warn', $this->check()['status']);

        $this->travel(25)->hours();
        $this->assertSame('ok', $this->check()['status']);
    }

    public function test_records_older_than_thirty_days_are_pruned(): void
    {
        $this->slowQuery('select old', null, 600);
        $this->travel(31)->days();
        $this->slowQuery('select new', null, 600);

        $this->artisan('model:prune', ['--model' => [SlowQuery::class]])->assertSuccessful();

        $this->assertSame(['select new'], SlowQuery::query()->pluck('sql')->all());
    }

    public function test_normalizing_keeps_identifiers_and_placeholders(): void
    {
        $this->assertSame(
            'select "t2"."id" from "pds_profiles" as "t2" where "t2"."user_id" = ? and x > ? limit ?',
            SlowQueryRecorder::normalize("select \"t2\".\"id\"\n  from \"pds_profiles\" as \"t2\" where \"t2\".\"user_id\" = ? and x > -1.5 limit 15"),
        );
        $this->assertSame('where name = ? or note = ?', SlowQueryRecorder::normalize("where name = 'O''Brien' or note = 'it\\'s'"));
    }

    private function slowQuery(string $sql, ?string $location, int $ms): void
    {
        SlowQuery::query()->create(['sql_hash' => sha1($sql), 'sql' => $sql, 'location' => $location, 'source' => 'GET /admin/hr', 'duration_ms' => $ms]);
    }

    /**
     * @return array{group: string, label: string, status: string, detail: string}
     */
    private function check(): array
    {
        return collect(app(HealthChecks::class)->run())->firstWhere('label', 'Slow database queries');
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
