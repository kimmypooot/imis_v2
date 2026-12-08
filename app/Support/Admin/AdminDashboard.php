<?php

namespace App\Support\Admin;

use App\Enums\AuditEvent;
use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\LoginHistory;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The admin command center's figures: security in the last 24 hours,
 * accounts to review, recent changes and the trends behind them. Server
 * status and what needs doing are AdminAttention.
 *
 * Every section is computed only if the viewer may see the underlying
 * module, and every figure is a real count — a section the viewer can't
 * see is null, not zero.
 */
class AdminDashboard
{
    private const TREND_DAYS = 14;

    private const IDLE_DAYS = 90;

    public function __construct(private readonly User $viewer) {}

    /**
     * @return array<string, mixed>
     */
    public function build(): array
    {
        $users = $this->can(PermissionName::UsersView);
        $systems = $this->can(PermissionName::ApplicationsView);
        $access = $systems || $this->can(PermissionName::ApplicationsManageAccess);
        $logs = $this->can(PermissionName::AuditLogsView);
        $sessions = $this->can(PermissionName::SessionsView);

        return [
            'generatedAt' => now()->toIso8601String(),
            'security' => $logs ? $this->security($sessions) : null,
            'accounts' => $users ? $this->accounts() : null,
            'loginTrend' => $logs ? $this->loginTrend() : null,
            'accessBySystem' => $access ? $this->accessBySystem() : null,
            'recentActivity' => $logs ? $this->recentActivity() : null,
        ];
    }

    private function can(PermissionName $permission): bool
    {
        return $this->viewer->hasPermission($permission->value);
    }

    /**
     * The last 24 hours. `signedIn` is null without sessions.view.
     *
     * @return array<string, int|null>
     */
    private function security(bool $sessions): array
    {
        $counts = AuditLog::query()
            ->where('created_at', '>=', now()->subDay())
            ->toBase()
            ->selectRaw('event, count(*) as total')
            ->groupBy('event')
            ->pluck('total', 'event');
        $sum = fn (AuditEvent ...$events): int => (int) collect($events)->sum(fn (AuditEvent $event) => $counts[$event->value] ?? 0);

        return [
            'failed' => $sum(AuditEvent::AuthLoginFailed),
            'lockouts' => $sum(AuditEvent::AuthLockout, AuditEvent::AuthLoginBlocked),
            'roleChanges' => $sum(AuditEvent::UserRolesChanged, AuditEvent::RoleCreated, AuditEvent::RolePermissionsChanged),
            'newAccounts' => $sum(AuditEvent::UserCreated, AuditEvent::UsersImported),
            'signedIn' => $sessions ? $this->activeSessionCount() : null,
        ];
    }

    /**
     * Active accounts worth a look.
     *
     * @return array<string, int>
     */
    private function accounts(): array
    {
        $active = fn () => User::query()->where('status', UserStatus::Active->value);

        return [
            'active' => $active()->count(),
            'neverSignedIn' => $active()->whereNull('last_login_at')->count(),
            'idle' => $active()->where('last_login_at', '<', now()->subDays(self::IDLE_DAYS))->count(),
            'idleDays' => self::IDLE_DAYS,
            'superAdmins' => $active()->whereHas('activeRoles', fn ($roles) => $roles->where('name', RoleName::SuperAdmin->value))->count(),
        ];
    }

    private function activeSessionCount(): ?int
    {
        if (config('session.driver') !== 'database') {
            return null;
        }

        return DB::table(config('session.table', 'sessions'))
            ->whereNotNull('user_id')
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->getTimestamp())
            ->count();
    }

    /**
     * Sign-ins per day for the last 14 days, zero-filled.
     *
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    private function loginTrend(): array
    {
        $start = today()->subDays(self::TREND_DAYS - 1);

        $counts = LoginHistory::query()
            ->where('logged_in_at', '>=', $start)
            ->get(['logged_in_at'])
            ->countBy(fn (LoginHistory $login) => $login->logged_in_at->toDateString());

        $days = collect(CarbonPeriod::create($start, today()));

        return [
            'labels' => $days->map(fn ($day) => $day->format('M j'))->all(),
            'values' => $days->map(fn ($day) => $counts[$day->toDateString()] ?? 0)->all(),
        ];
    }

    /**
     * People with a role in each system (the 12 with the most).
     *
     * @return array{labels: array<int, string>, values: array<int, int>}
     */
    private function accessBySystem(): array
    {
        $systems = Application::query()
            ->withCount('accessGrants')
            ->orderByDesc('access_grants_count')
            ->orderBy('name')
            ->limit(12)
            ->get(['id', 'name', 'short_name']);

        return [
            'labels' => $systems->map(fn (Application $system) => $system->short_name ?: $system->name)->all(),
            'values' => $systems->pluck('access_grants_count')->all(),
        ];
    }

    /**
     * Changes only: record views, prints, exports and sign-ins would push
     * them off the card. A run of the same action by the same person is one
     * entry with a count. The audit log still lists everything.
     *
     * @return array<int, array<string, mixed>>
     */
    private function recentActivity(): array
    {
        $notChanges = array_filter(AuditEvent::cases(), fn (AuditEvent $event): bool => preg_match('/(viewed|_read|printed|exported)$|^auth\.(login|logout|login_failed|passkey_login)$/', $event->value) === 1);

        // shortcut: groups within the newest 60 entries; a longer bulk run shows fewer than 6 rows.
        return AuditLog::query()
            ->whereNotIn('event', array_column($notChanges, 'value'))
            ->latest('created_at')
            ->latest('id')
            ->limit(60)
            ->get(['id', 'event', 'actor_label', 'description', 'created_at'])
            ->chunkWhile(fn (AuditLog $log, int $key, $run) => $log->event === $run->last()->event && $log->actor_label === $run->last()->actor_label)
            ->take(6)
            ->map(function ($run) {
                $log = $run->first();

                return [
                    'id' => $log->id,
                    'event' => $log->event->label(),
                    // The snapshot is "Name <email>"; the card shows the name only.
                    'actor' => $log->actor_label ? trim(Str::before($log->actor_label, ' <')) : 'System',
                    'actor_label' => $log->actor_label,
                    'description' => $log->description,
                    'count' => $run->count(),
                    'created_at' => $log->created_at->toIso8601String(),
                ];
            })
            ->values()
            ->all();
    }
}
