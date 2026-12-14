<?php

namespace App\Support\System;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\ScheduledTaskPause;
use App\Models\User;
use App\Support\Settings\Settings;

/**
 * What can be done about each check that isn't OK, for the "needs attention"
 * list on System Health: a button where the app can safely fix it (`action`),
 * a page to go to (`link`), or what to do on the server (`hint`). Settings in
 * `.env`, migrations and cron are deliberately left to whoever runs the server.
 */
class HealthFixes
{
    private const HINTS = [
        'Encryption key (APP_KEY)' => 'Put the APP_KEY back in .env on the server, then run php artisan config:cache.',
        'Encrypted records can be read' => 'Put the previous APP_KEY back in .env, then run php artisan config:cache. Do not generate a new key.',
        'Debug mode' => 'Set APP_DEBUG=false in .env, then run php artisan config:cache.',
        'Site address uses HTTPS' => 'Set APP_URL to the https:// address in .env, then run php artisan config:cache.',
        'Sign-in cookie sent over HTTPS only' => 'Set SESSION_SECURE_COOKIE=true in .env, then run php artisan config:cache.',
        'Migrations' => 'Back up the database first, then run php artisan migrate --force on the server.',
        'Outgoing mail' => 'Set MAIL_MAILER and the other MAIL_ settings in .env, then run php artisan config:cache.',
        'Free disk space' => 'Free up space on the server, for example old backups or log files.',
        'Scheduler (cron)' => 'On the server, add to cron (every minute): php artisan schedule:run. On Windows, use Task Scheduler.',
        'Slow pages' => 'See the Slow pages table below to find the pages to improve.',
        'Slow database queries' => 'See the Slow queries table below to find the queries to improve.',
    ];

    public function __construct(private readonly ScheduleMonitor $schedule) {}

    /**
     * Adds `fix` to every check that isn't OK.
     *
     * @param  array<int, array{group: string, label: string, status: string, detail: string}>  $checks
     * @return array<int, array<string, mixed>>
     */
    public function attach(array $checks, User $user): array
    {
        return array_map(
            fn (array $check) => $check['status'] === 'ok' ? $check : [...$check, 'fix' => $this->fixFor($check, $user)],
            $checks,
        );
    }

    /**
     * @param  array{group: string, label: string}  $check
     * @return array{hint?: string, action?: array{label: string, url: string, data: array<string, string>}, link?: array{label: string, url: string}}
     */
    private function fixFor(array $check, User $user): array
    {
        $label = $check['label'];

        return match (true) {
            $label === 'Failed background jobs' => $this->action($user, 'Retry all', '/admin/system-health/retry-failed-jobs'),
            $label === 'Waiting background jobs' => $this->runQueue($user),
            $label === 'Automatic backups' => $this->backup($user),
            $label === 'Never-expiring .env tokens' => $user->hasPermission(PermissionName::ApiTokensManage->value)
                ? ['link' => ['label' => 'Open Integration Tokens', 'url' => '/admin/api-tokens']]
                : ['hint' => 'Ask someone who can manage Integration Tokens.'],
            isset(self::HINTS[$label]) => ['hint' => self::HINTS[$label]],
            $check['group'] === 'Scheduler' => $this->task($label, $user),
            default => ['hint' => 'Ask the server administrator to check this; the detail above says what failed.'],
        };
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function action(User $user, string $label, string $url, array $data = []): array
    {
        return $user->can('manage', ScheduledTaskPause::class)
            ? ['action' => compact('label', 'url', 'data')]
            : ['hint' => 'Someone who can manage Scheduled Tasks can fix this.'];
    }

    /** @return array<string, mixed> */
    private function runQueue(User $user): array
    {
        $task = collect($this->schedule->tasks())->first(fn (array $task) => str_starts_with($task['name'], 'queue:work'));

        return $task
            ? $this->action($user, 'Send them now', '/admin/scheduled-tasks/run', ['task' => $task['name']])
            : ['hint' => 'Start a queue worker on the server: php artisan queue:work.'];
    }

    /** @return array<string, mixed> */
    private function backup(User $user): array
    {
        if (! Settings::get('backup_schedule_enabled')) {
            return ['hint' => 'Turn on nightly backups in System Settings.', 'link' => ['label' => 'Open System Settings', 'url' => '/admin/settings']];
        }

        // Same rule as BackupController: Super Administrators only.
        return $user->hasRole(RoleName::SuperAdmin) && $user->hasPermission(PermissionName::BackupsCreate->value)
            ? ['action' => ['label' => 'Back up now', 'url' => '/admin/backup/files', 'data' => []]]
            : ['hint' => 'A Super Administrator can back up now from the Backup page.'];
    }

    /**
     * Only a pause can be fixed from here: a run started by hand doesn't
     * count for System Health (see ScheduledTasks).
     *
     * @return array<string, mixed>
     */
    private function task(string $name, User $user): array
    {
        if (ScheduledTaskPause::query()->where('task', $name)->exists()) {
            return $this->action($user, 'Resume', '/admin/scheduled-tasks/resume', ['task' => $name]);
        }

        return [
            'hint' => 'This clears once the scheduler (cron) runs the task on time.',
            'link' => ['label' => 'Open Scheduled Tasks', 'url' => '/admin/scheduled-tasks'],
        ];
    }
}
