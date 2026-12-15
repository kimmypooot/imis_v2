<?php

namespace App\Support\Admin;

use App\Enums\ApiIntegration;
use App\Enums\AuditEvent;
use App\Enums\FeedbackStatus;
use App\Enums\PermissionName;
use App\Enums\UserStatus;
use App\Models\ApiToken;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Feedback;
use App\Models\User;
use App\Support\Security\AccountLifecycle;
use App\Support\System\HealthChecks;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The admin dashboard's "Needs attention" list: what an administrator
 * should look at now, each with the page that settles it. Problems the
 * health checks find (backups, scheduler, failed jobs, mail, ...), API
 * tokens that stopped or are about to stop a feed, systems left in
 * maintenance, sign-in lockouts, accounts the nightly lifecycle run will
 * deactivate, and new feedback. Each source shows only to whoever may
 * open the page it links to; an empty list means all clear.
 */
class AdminAttention
{
    /** Failed sign-ins in the last day before they are worth a look (lockouts always are). */
    private const FAILED_SIGN_IN_THRESHOLD = 10;

    /** The health check that says whether cron runs the scheduler at all. */
    private const CRON_CHECK = 'Scheduler (cron)';

    /** Order on the page: problems first, then warnings, then the rest. */
    private const KIND_ORDER = ['problem' => 0, 'warning' => 1, 'security' => 2, 'review' => 3, 'notice' => 4];

    /** Health checks shown as status tiles, whether or not they are OK. */
    private const TILES = ['Automatic backups' => 'Backups', self::CRON_CHECK => 'Scheduler', 'Outgoing mail' => 'Email'];

    /** @var array<int, array<string, string>>|null */
    private ?array $checks = null;

    public function __construct(
        private readonly HealthChecks $health,
        private readonly AccountLifecycle $lifecycle,
    ) {}

    /**
     * @return array<int, array{key: string, kind: string, title: string, meta: string, href: string, action: string}>
     */
    public function for(User $viewer): array
    {
        $can = fn (PermissionName $permission): bool => $viewer->hasPermission($permission->value);

        $items = collect()
            ->merge($can(PermissionName::SettingsView) ? $this->healthItems($can) : [])
            ->merge($can(PermissionName::ApiTokensManage) ? $this->tokenItems() : [])
            ->merge($can(PermissionName::ApplicationsView) ? $this->maintenanceItems() : [])
            ->merge($can(PermissionName::AuditLogsView) ? $this->signInItems() : [])
            ->merge($can(PermissionName::UsersView) ? $this->lifecycleItems() : [])
            ->merge($can(PermissionName::UsersView) && $can(PermissionName::ApplicationsManageAccess) ? $this->noAccessItems() : [])
            ->merge($can(PermissionName::FeedbackView) ? $this->feedbackItems() : []);

        return $items->sortBy(fn (array $item) => self::KIND_ORDER[$item['kind']])->values()->all();
    }

    /**
     * The status strip: each tile is "ok", "warn" or "fail" and opens the
     * page that settles it.
     *
     * @return array<int, array{label: string, status: string, detail: string, href: string}>
     */
    public function status(User $viewer): array
    {
        $tiles = collect();

        if ($viewer->hasPermission(PermissionName::SettingsView->value)) {
            $checks = collect($this->checks())->keyBy('label');

            foreach (self::TILES as $check => $label) {
                if ($checks->has($check)) {
                    $tiles->push(['label' => $label, 'status' => $checks[$check]['status'], 'detail' => $checks[$check]['detail'], 'href' => '/admin/system-health']);
                }
            }
        }

        if ($viewer->hasPermission(PermissionName::UsersView->value)) {
            $active = User::query()->where('status', UserStatus::Active)->count();
            $today = User::query()->where('status', UserStatus::Active)->where('last_login_at', '>=', now()->startOfDay())->count();

            $tiles->push([
                'label' => 'Signed in today',
                'status' => 'ok',
                'detail' => "{$today} of {$active} active accounts",
                'href' => '/users',
            ]);
        }

        if ($viewer->hasPermission(PermissionName::ApplicationsView->value)) {
            $total = Application::query()->count();
            $active = Application::query()->active()->count();
            $maintenance = Application::query()->where('under_maintenance', true)->count();

            $tiles->push([
                'label' => 'Systems',
                'status' => $maintenance ? 'warn' : 'ok',
                'detail' => "{$active} of {$total} active".($maintenance ? ", {$maintenance} in maintenance" : ''),
                'href' => '/admin/applications',
            ]);
        }

        return $tiles->all();
    }

    /**
     * Run once per request: the list and the tiles share it.
     *
     * @return array<int, array<string, string>>
     */
    private function checks(): array
    {
        return $this->checks ??= $this->health->run();
    }

    /**
     * Each health check that is not OK, linked to the page that fixes it.
     * Scheduled tasks are one row between them, and none at all while cron
     * itself is not running (that is the cause, and has its own row).
     *
     * @param  callable(PermissionName): bool  $can
     * @return array<int, array<string, string>>
     */
    private function healthItems(callable $can): array
    {
        [$tasks, $checks] = collect($this->checks())
            ->reject(fn (array $check) => $check['status'] === 'ok')
            ->partition(fn (array $check) => $check['group'] === 'Scheduler' && $check['label'] !== self::CRON_CHECK);

        $cronDown = $checks->contains(fn (array $check) => $check['label'] === self::CRON_CHECK);

        $items = $checks->map(function (array $check) use ($can) {
            [$href, $action] = match (true) {
                $check['group'] === 'Backups' && $can(PermissionName::BackupsCreate) => ['/admin/backup', 'Open backups'],
                $check['group'] === 'Scheduler' => ['/admin/scheduled-tasks', 'Open tasks'],
                $check['group'] === 'Integrations' && $can(PermissionName::ApiTokensManage) => ['/admin/api-tokens', 'Open tokens'],
                default => ['/admin/system-health', 'Open health'],
            };

            return [
                'key' => 'health-'.Str::slug($check['group'].' '.$check['label']),
                'kind' => $check['status'] === 'fail' ? 'problem' : 'warning',
                'title' => $check['label'],
                'meta' => $check['detail'],
                'href' => $href,
                'action' => $action,
            ];
        });

        if ($tasks->isNotEmpty() && ! $cronDown) {
            // "imis:backup --if-enabled" reads as "imis:backup".
            $names = $tasks->map(fn (array $check) => Str::before($check['label'], ' '));
            $count = $tasks->count();

            $items->push([
                'key' => 'health-scheduled-tasks',
                'kind' => $tasks->contains('status', 'fail') ? 'problem' : 'warning',
                'title' => $count === 1 ? "Scheduled task {$names->first()} needs a look" : "{$count} scheduled tasks need a look",
                'meta' => $count === 1
                    ? $tasks->first()['detail']
                    : $names->take(3)->implode(' · ').($count > 3 ? ' and '.($count - 3).' more' : ''),
                'href' => '/admin/scheduled-tasks',
                'action' => 'Open tasks',
            ]);
        }

        return $items->values()->all();
    }

    /**
     * A connected system whose feed has stopped (every token expired) or
     * will stop within 14 days (no live token lasts longer).
     *
     * @return array<int, array<string, string>>
     */
    private function tokenItems(): array
    {
        return ApiToken::query()
            ->whereNull('revoked_at')
            ->get()
            ->groupBy(fn (ApiToken $token) => $token->integration->value)
            ->map(function (Collection $tokens, string $integration) {
                $live = $tokens->reject(fn (ApiToken $token) => $token->isExpired());
                $system = ApiIntegration::from($integration)->label();

                if ($live->isEmpty()) {
                    return [
                        'key' => "token-expired-{$integration}",
                        'kind' => 'problem',
                        'title' => "{$system}'s API token has expired",
                        'meta' => 'Its feed is refused until a new token is issued',
                        'href' => '/admin/api-tokens',
                        'action' => 'Issue token',
                    ];
                }

                if ($live->every(fn (ApiToken $token) => $token->expiresSoon())) {
                    $expires = $live->max('expires_at');

                    return [
                        'key' => "token-expiring-{$integration}",
                        'kind' => 'warning',
                        'title' => "{$system}'s API token expires soon",
                        'meta' => 'On '.$expires->format('j M Y').'; issue a new one and give it to the system',
                        'href' => '/admin/api-tokens',
                        'action' => 'Issue token',
                    ];
                }

                return null;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function maintenanceItems(): array
    {
        $systems = Application::query()->where('under_maintenance', true)->orderBy('maintenance_started_at')->get(['name', 'short_name', 'maintenance_started_at']);

        if ($systems->isEmpty()) {
            return [];
        }

        $count = $systems->count();
        $oldest = $systems->first()->maintenance_started_at;

        return [[
            'key' => 'systems-maintenance',
            'kind' => 'notice',
            'title' => $count === 1 ? '1 system is in maintenance' : "{$count} systems are in maintenance",
            'meta' => $systems->take(3)->map(fn (Application $system) => $system->short_name ?: $system->name)->implode(' · ')
                .($count > 3 ? ' and '.($count - 3).' more' : '')
                .($oldest ? ' · since '.$oldest->diffForHumans() : ''),
            'href' => '/admin/applications',
            'action' => 'Review',
        ]];
    }

    /**
     * Lockouts, or many failed sign-ins, in the last 24 hours.
     *
     * @return array<int, array<string, string>>
     */
    private function signInItems(): array
    {
        $counts = AuditLog::query()
            ->whereIn('event', [AuditEvent::AuthLoginFailed, AuditEvent::AuthLockout])
            ->where('created_at', '>=', now()->subDay())
            ->toBase()
            ->selectRaw('event, count(*) as total')
            ->groupBy('event')
            ->pluck('total', 'event');

        $failed = (int) ($counts[AuditEvent::AuthLoginFailed->value] ?? 0);
        $lockouts = (int) ($counts[AuditEvent::AuthLockout->value] ?? 0);

        if ($lockouts === 0 && $failed < self::FAILED_SIGN_IN_THRESHOLD) {
            return [];
        }

        return [[
            'key' => 'sign-in-failures',
            'kind' => 'security',
            'title' => $lockouts
                ? ($lockouts === 1 ? '1 sign-in lockout in the last 24 hours' : "{$lockouts} sign-in lockouts in the last 24 hours")
                : "{$failed} failed sign-ins in the last 24 hours",
            'meta' => $failed === 1 ? '1 failed sign-in' : "{$failed} failed sign-ins",
            'href' => '/admin/audit-logs?event='.($lockouts ? AuditEvent::AuthLockout->value : AuditEvent::AuthLoginFailed->value),
            'action' => 'View log',
        ]];
    }

    /**
     * Accounts the nightly lifecycle run will deactivate (separated, or idle
     * past the limit in System Settings), so a mistake can be caught first.
     *
     * @return array<int, array<string, string>>
     */
    private function lifecycleItems(): array
    {
        $due = $this->lifecycle->due();
        $users = collect($due['separated'])->merge($due['dormant']);

        if ($users->isEmpty()) {
            return [];
        }

        $count = $users->count();

        return [[
            'key' => 'accounts-to-deactivate',
            'kind' => 'review',
            'title' => $count === 1 ? '1 account is due for deactivation' : "{$count} accounts are due for deactivation",
            'meta' => $users->take(3)->pluck('name')->implode(' · ').($count > 3 ? ' and '.($count - 3).' more' : '')
                .' · separated, or not used for too long; the nightly run deactivates them',
            'href' => '/users',
            'action' => 'Review',
        ]];
    }

    /**
     * Active accounts that can't open any system yet (onboarding gaps).
     *
     * @return array<int, array<string, string>>
     */
    private function noAccessItems(): array
    {
        $query = User::query()->where('status', UserStatus::Active->value)->doesntHave('applicationAccess');
        $count = (clone $query)->count();

        if ($count === 0) {
            return [];
        }

        return [[
            'key' => 'users-without-access',
            'kind' => 'review',
            'title' => $count === 1 ? '1 active account has no system access' : "{$count} active accounts have no system access",
            'meta' => $query->orderBy('name')->limit(3)->pluck('name')->implode(' · ').($count > 3 ? ' and '.($count - 3).' more' : ''),
            'href' => '/admin/user-access',
            'action' => 'Assign access',
        ]];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function feedbackItems(): array
    {
        $new = Feedback::query()->where('status', FeedbackStatus::New)->count();

        if ($new === 0) {
            return [];
        }

        $oldest = Feedback::query()->where('status', FeedbackStatus::New)->oldest()->value('created_at');

        return [[
            'key' => 'feedback-new',
            'kind' => 'review',
            'title' => $new === 1 ? '1 new feedback to read' : "{$new} new feedback to read",
            'meta' => 'Oldest from '.$oldest->diffForHumans(),
            'href' => '/admin/feedback',
            'action' => 'Read',
        ]];
    }
}
