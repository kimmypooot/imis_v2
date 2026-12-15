<?php

namespace Tests\Feature\Admin;

use App\Enums\ApiIntegration;
use App\Enums\AuditEvent;
use App\Enums\FeedbackStatus;
use App\Models\ApiToken;
use App\Models\Application;
use App\Models\ApplicationAccess;
use App\Models\ApplicationRole;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Feedback;
use App\Models\LoginHistory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\System\HealthChecks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Migrations register real hub systems (e.g. TIMS); these tests count their own.
        Application::query()->delete();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_user_without_an_admin_qualifying_permission_receives_403(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_attention_is_empty_when_nothing_needs_doing(): void
    {
        $viewer = $this->userWithPermissions(['api_tokens.manage', 'applications.view', 'audit_logs.view', 'users.view', 'feedback.view']);
        ApiToken::factory()->create(['expires_at' => now()->addMonths(3)]);
        Application::factory()->inactive()->create();

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->missing('attention')
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('attention', [])));
    }

    public function test_attention_flags_a_stopped_feed_and_one_about_to_stop(): void
    {
        $viewer = $this->userWithPermissions(['api_tokens.manage']);
        ApiToken::factory()->create(['integration' => ApiIntegration::Cares, 'expires_at' => now()->subDay()]);
        ApiToken::factory()->create(['integration' => ApiIntegration::Tims, 'expires_at' => now()->addDays(5)]);
        // A newer token that lasts keeps BMIS's feed going: nothing to flag.
        ApiToken::factory()->create(['integration' => ApiIntegration::Bmis, 'expires_at' => now()->subDay()]);
        ApiToken::factory()->create(['integration' => ApiIntegration::Bmis, 'expires_at' => now()->addYear()]);

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('attention', 2)
                ->where('attention.0.key', 'token-expired-cares')
                ->where('attention.0.kind', 'problem')
                ->where('attention.1.key', 'token-expiring-tims')
                ->where('attention.1.kind', 'warning')));
    }

    public function test_attention_flags_lockouts_but_not_a_few_failed_sign_ins(): void
    {
        $viewer = $this->userWithPermissions(['audit_logs.view']);
        AuditLog::factory()->count(3)->create(['event' => AuditEvent::AuthLoginFailed]);

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('attention', [])));

        AuditLog::factory()->create(['event' => AuditEvent::AuthLockout]);
        // Older than a day: not counted.
        AuditLog::factory()->create(['event' => AuditEvent::AuthLockout, 'created_at' => now()->subDays(2)]);

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('attention', 1)
                ->where('attention.0.kind', 'security')
                ->where('attention.0.title', '1 sign-in lockout in the last 24 hours')
                ->where('attention.0.href', '/admin/audit-logs?event=auth.lockout')));
    }

    public function test_attention_lists_new_feedback_systems_in_maintenance_and_accounts_due_for_deactivation(): void
    {
        $viewer = $this->userWithPermissions(['feedback.view', 'applications.view', 'users.view']);
        Feedback::factory()->count(2)->create();
        Feedback::factory()->create(['status' => FeedbackStatus::Resolved]);
        Application::factory()->create(['under_maintenance' => true, 'maintenance_started_at' => now()]);
        Employee::factory()->separated()->create();

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('attention', 3)
                ->where('attention.0.key', 'accounts-to-deactivate')
                ->where('attention.1.key', 'feedback-new')
                ->where('attention.1.title', '2 new feedback to read')
                ->where('attention.2.key', 'systems-maintenance')));
    }

    public function test_attention_lists_active_accounts_without_system_access_for_whoever_can_assign_it(): void
    {
        $viewer = $this->userWithPermissions(['users.view', 'applications.manage_access']);
        User::factory()->create(['name' => 'Ana Reyes']);
        User::factory()->inactive()->create();
        ApplicationAccess::factory()->forRole(ApplicationRole::factory()->for(Application::factory())->create())->create(['user_id' => $viewer->id]);

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('attention', 1)
                ->where('attention.0.title', '1 active account has no system access')
                ->where('attention.0.meta', 'Ana Reyes')
                ->where('attention.0.href', '/admin/user-access')));
    }

    public function test_attention_shows_health_check_warnings_to_whoever_can_see_settings(): void
    {
        // Tests send mail to the `array` mailer, which the health check warns about.
        $this->actingAs($this->userWithPermissions(['settings.view']))->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('attention', fn ($items) => collect($items)->contains(fn ($item) => $item['title'] === 'Outgoing mail' && $item['href'] === '/admin/system-health'))));
    }

    public function test_scheduled_tasks_are_one_row_and_none_while_cron_is_down(): void
    {
        $viewer = $this->userWithPermissions(['settings.view']);
        $task = fn (string $name, string $status) => ['group' => 'Scheduler', 'label' => $name, 'status' => $status, 'detail' => 'Last ran 2 days ago'];
        $tasks = [$task('imis:backup --if-enabled', 'warn'), $task('imis:prune-logs', 'fail'), $task('imis:leave-accrual', 'warn')];

        $this->mock(HealthChecks::class)->shouldReceive('run')->andReturn([
            ['group' => 'Scheduler', 'label' => 'Scheduler (cron)', 'status' => 'fail', 'detail' => 'No scheduled job has ever run'],
            ...$tasks,
        ]);

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('attention', 1)
                ->where('attention.0.title', 'Scheduler (cron)')));

        $this->mock(HealthChecks::class)->shouldReceive('run')->andReturn([
            ['group' => 'Scheduler', 'label' => 'Scheduler (cron)', 'status' => 'ok', 'detail' => 'Last ran 1 minute ago'],
            ...$tasks,
        ]);

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->has('attention', 1)
                ->where('attention.0.kind', 'problem')
                ->where('attention.0.title', '3 scheduled tasks need a look')
                ->where('attention.0.meta', 'imis:backup · imis:prune-logs · imis:leave-accrual')));
    }

    public function test_attention_leaves_out_what_the_viewer_cannot_open(): void
    {
        $viewer = $this->userWithPermissions(['users.view']);
        Feedback::factory()->create();
        ApiToken::factory()->create(['expires_at' => now()->subDay()]);
        AuditLog::factory()->create(['event' => AuditEvent::AuthLockout]);

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('attention', [])));
    }

    public function test_dashboard_sections_are_scoped_to_what_the_viewer_can_see(): void
    {
        $user = $this->userWithPermissions(['users.view']);

        $this->actingAs($user)->get('/admin')->assertInertia(fn ($page) => $page
            ->component('Admin/Index')
            ->whereNot('dashboard.accounts', null)
            ->where('dashboard.security', null)
            ->where('dashboard.loginTrend', null)
            ->where('dashboard.recentActivity', null));
    }

    public function test_recent_activity_shows_the_actor_name_without_the_email(): void
    {
        $viewer = $this->userWithPermissions(['audit_logs.view']);
        $actor = User::factory()->create(['name' => 'Juan Dela Cruz', 'email' => 'jdcruz@example.test']);
        app(AuditLogger::class)->recordFor($actor, AuditEvent::UserUpdated, 'Updated a user');

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn ($page) => $page
            ->where('dashboard.recentActivity.0.actor', 'Juan Dela Cruz')
            ->where('dashboard.recentActivity.0.actor_label', 'Juan Dela Cruz <jdcruz@example.test>'));
    }

    public function test_recent_activity_leaves_out_views_and_sign_ins(): void
    {
        $viewer = $this->userWithPermissions(['audit_logs.view']);
        $audit = app(AuditLogger::class);
        $audit->recordFor($viewer, AuditEvent::UserUpdated, 'Updated a user');
        $audit->recordFor($viewer, AuditEvent::LeaveCardViewed, 'Viewed a leave card');
        $audit->recordFor($viewer, AuditEvent::AuthLogin, 'Signed in');

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn ($page) => $page
            ->has('dashboard.recentActivity', 1)
            ->where('dashboard.recentActivity.0.description', 'Updated a user'));
    }

    public function test_dashboard_reports_real_counts(): void
    {
        $viewer = $this->userWithPermissions(['users.view', 'applications.view', 'audit_logs.view']);
        $viewer->forceFill(['last_login_at' => now()])->save();
        User::factory()->create(['last_login_at' => now()->subDays(100)]);
        User::factory()->inactive()->create();
        LoginHistory::query()->forceCreate(['username' => 'x', 'logged_in_at' => now()]);
        AuditLog::factory()->count(2)->create(['event' => AuditEvent::AuthLoginFailed]);
        AuditLog::factory()->create(['event' => AuditEvent::AuthLockout, 'created_at' => now()->subDays(2)]);
        Application::factory()->create(['under_maintenance' => true]);

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.accounts.active', 2)
            ->where('dashboard.accounts.neverSignedIn', 0)
            ->where('dashboard.accounts.idle', 1)
            ->where('dashboard.security.failed', 2)
            ->where('dashboard.security.lockouts', 0)
            ->where('dashboard.security.signedIn', null)
            ->where('dashboard.loginTrend.values', fn ($values) => count($values) === 14 && collect($values)->last() === 1)
            ->loadDeferredProps(fn (Assert $reload) => $reload
                // No settings.view: no server checks, only who signed in today and the systems tile.
                ->has('status', 2)
                ->where('status.0.label', 'Signed in today')
                ->where('status.0.detail', fn ($detail) => str_contains($detail, 'of 2 active accounts'))
                ->where('status.1.status', 'warn')));
    }

    public function test_a_run_of_the_same_change_is_one_entry(): void
    {
        $viewer = $this->userWithPermissions(['audit_logs.view']);
        $audit = app(AuditLogger::class);
        $audit->recordFor($viewer, AuditEvent::UserUpdated, 'One');
        $audit->recordFor($viewer, AuditEvent::UserUpdated, 'Two');

        $this->actingAs($viewer)->get('/admin')->assertInertia(fn (Assert $page) => $page
            ->has('dashboard.recentActivity', 1)
            ->where('dashboard.recentActivity.0.count', 2));
    }

    /**
     * @param  array<int, string>  $permissionNames
     */
    private function userWithPermissions(array $permissionNames): User
    {
        $user = User::factory()->create();
        $role = Role::factory()->create();

        foreach ($permissionNames as $name) {
            $role->permissions()->attach(
                Permission::query()->firstOrCreate(['name' => $name], ['display_name' => $name]),
            );
        }

        $user->roles()->attach($role);

        return $user;
    }
}
