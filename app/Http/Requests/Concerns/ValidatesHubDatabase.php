<?php

namespace App\Http\Requests\Concerns;

use App\Enums\PermissionName;
use App\Models\Application;
use Illuminate\Validation\Rule;

/**
 * The Database fields of a system (Hub Links Sync). Only someone who may
 * sync hub links can set them; for anyone else they must stay empty, and
 * the controller then leaves the stored values alone.
 */
trait ValidatesHubDatabase
{
    /**
     * @return array<string, mixed>
     */
    protected function hubDatabaseRules(): array
    {
        $forbidden = Rule::prohibitedIf(! $this->canManageHubDatabase());
        $imisDatabase = (string) config('database.connections.'.config('database.default').'.database');

        return [
            'database_name' => [$forbidden, 'nullable', 'string', 'regex:/^[A-Za-z0-9_$-]{1,64}$/', Rule::notIn([$imisDatabase])],
            'database_username' => [$forbidden, 'nullable', 'string', 'max:64'],
            'database_password' => [$forbidden, 'nullable', 'string', 'max:255'],
            'database_password_clear' => [$forbidden, 'nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function hubDatabaseMessages(): array
    {
        return [
            'database_name.regex' => 'Use the database name only: letters, digits, _ , - or $.',
            'database_name.not_in' => 'That is IMIS\'s own database. Enter the connected system\'s database.',
            'database_name.prohibited' => 'Only Super Administrators can set a system\'s database.',
        ];
    }

    /**
     * Puts the validated Database fields on the system (not saved). Left alone
     * for anyone who may not set them; a blank password keeps the stored one,
     * the clear switch removes it.
     */
    public function fillHubDatabase(Application $application): void
    {
        if (! $this->canManageHubDatabase()) {
            return;
        }

        $application->fill([
            'database_name' => $this->validated('database_name') ?: null,
            'database_username' => $this->validated('database_username') ?: null,
        ]);

        if ($this->boolean('database_password_clear')) {
            $application->setDatabasePassword(null);
        } elseif (filled($this->validated('database_password'))) {
            $application->setDatabasePassword($this->validated('database_password'));
        }
    }

    public function canManageHubDatabase(): bool
    {
        return (bool) $this->user()?->hasPermission(PermissionName::HubLinksSync->value);
    }
}
