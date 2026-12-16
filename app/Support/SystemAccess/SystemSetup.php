<?php

namespace App\Support\SystemAccess;

use App\Enums\AuditEvent;
use App\Enums\Status;
use App\Models\Application;
use App\Models\ApplicationAccess;
use App\Models\ApplicationRole;
use App\Models\Committee;
use App\Models\OrganizationalUnit;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Legacy\LegacyBridge;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

/**
 * Carries the finished system setup (systems, their roles and who holds
 * them) from one database to another, for a fresh install.
 *
 * A fresh install only gets the 24 systems the legacy import brings over;
 * systems and roles set up in IMIS 3 itself (TRAINS, CARES, HGE, the rebuilt
 * systems' roles, addresses, retired legacy systems) would otherwise be lost,
 * because the migrations that add some of them run before the import.
 *
 * Systems are matched by short name, roles by code (or name), people by
 * username and offices by code, so the file works across databases whose ids
 * differ. Systems and roles then take the ids they have in the file. Feed keys
 * are never exported: they are secrets, encrypted with each server's own key.
 * The same goes for database passwords (Hub Links Sync); database names and
 * usernames travel, but only fill a system whose own are still empty, since
 * names may differ between servers.
 * Access held through an office designation is left to
 * `imis:sync-office-admins`.
 */
class SystemSetup
{
    public const FORMAT = 1;

    private const SYSTEM_FIELDS = [
        'name', 'short_name', 'description', 'icon', 'url', 'feed_url', 'category', 'external',
        'featured', 'status', 'visibility', 'requires_access', 'sort_order',
    ];

    /** Exported, but imported only where the target has none yet. */
    private const DATABASE_FIELDS = ['database_name', 'database_username'];

    private const ROLE_FIELDS = ['name', 'code', 'description', 'launch_url', 'status', 'sort_order'];

    /** Tables that point at a system, besides its roles and access. */
    private const SYSTEM_REFERENCES = ['application_listings', 'sso_sessions', 'sso_tokens', 'system_access_logs'];

    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<string> */
    private array $warnings = [];

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return array{format: int, exported_at: string, systems: list<array<string, mixed>>}
     */
    public function export(): array
    {
        $systems = Application::query()
            ->with([
                'organizationalUnit:id,code,name',
                'listedUnits:id,code,name',
                'listedCommittees:id,name',
                'roles' => fn ($query) => $query->reorder('id'),
                'accessGrants' => fn ($query) => $query->where('via_designation', false)->orderBy('id')
                    ->with(['user:id,username', 'role:id,name,code', 'grantedBy:id,username']),
            ])
            ->orderBy('id')
            ->get();

        return [
            'format' => self::FORMAT,
            'exported_at' => now()->toIso8601String(),
            'systems' => $systems->map(fn (Application $system) => [
                'id' => $system->id,
                ...collect([...self::SYSTEM_FIELDS, ...self::DATABASE_FIELDS])->mapWithKeys(fn (string $field) => [$field => $system->getAttribute($field)])->all(),
                'hub_connected' => $system->hub_connected_at !== null,
                'office' => $this->office($system->organizationalUnit),
                'listed_offices' => $system->listedUnits->map(fn (OrganizationalUnit $unit) => $this->office($unit))->values()->all(),
                'listed_committees' => $system->listedCommittees->pluck('name')->values()->all(),
                'roles' => $system->roles->map(fn (ApplicationRole $role) => [
                    'id' => $role->id,
                    ...collect(self::ROLE_FIELDS)->mapWithKeys(fn (string $field) => [$field => $role->getAttribute($field)])->all(),
                ])->values()->all(),
                'access' => $system->accessGrants->map(fn (ApplicationAccess $grant) => [
                    'username' => $grant->user->username,
                    'role' => $grant->role->code ?? $grant->role->name,
                    'granted_by' => $grant->grantedBy?->username,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * Makes this database's systems, roles and direct access match the file.
     * Without $apply everything is rolled back, so the report is a preview.
     *
     * @param  array<string, mixed>  $setup
     * @return array{counts: array<string, int>, warnings: list<string>}
     */
    public function import(array $setup, bool $apply): array
    {
        $this->counts = [];
        $this->warnings = [];
        $systems = $this->validated($setup);

        LegacyBridge::withoutSyncing(function () use ($systems, $apply) {
            DB::beginTransaction();

            try {
                $this->removeSystemsNotIn($systems);
                $this->renumber($systems);

                foreach ($systems as $entry) {
                    $this->applySystem($entry);
                }

                if ($apply) {
                    $this->audit->record(AuditEvent::ApplicationUpdated, 'Imported the system setup (systems, roles and access) from a setup file', null, [
                        'counts' => $this->counts,
                    ]);
                    DB::commit();
                } else {
                    DB::rollBack();
                }
            } catch (\Throwable $exception) {
                DB::rollBack();

                throw $exception;
            }
        });

        if ($apply && DB::getDriverName() !== 'sqlite') {
            // Ids were moved through temporary numbers; start new ones after the highest.
            DB::statement('ALTER TABLE applications AUTO_INCREMENT = 1');
            DB::statement('ALTER TABLE application_roles AUTO_INCREMENT = 1');
        }

        return ['counts' => array_filter($this->counts), 'warnings' => $this->warnings];
    }

    /**
     * @param  array<string, mixed>  $setup
     * @return list<array<string, mixed>>
     */
    private function validated(array $setup): array
    {
        if (($setup['format'] ?? null) !== self::FORMAT || ! is_array($setup['systems'] ?? null) || $setup['systems'] === []) {
            throw new InvalidArgumentException('This is not a system setup file (made by imis:export-systems).');
        }

        $systems = array_values($setup['systems']);
        $systemIds = array_column($systems, 'id');
        $shortNames = array_column($systems, 'short_name');
        $roleIds = collect($systems)->flatMap(fn (array $system) => array_column($system['roles'] ?? [], 'id'))->all();

        foreach ($systems as $system) {
            if (! is_int($system['id'] ?? null) || ! is_string($system['short_name'] ?? null) || ! is_array($system['roles'] ?? null) || ! is_array($system['access'] ?? null)) {
                throw new InvalidArgumentException('Every system needs an id, a short name, roles and access.');
            }

            foreach ($system['roles'] as $role) {
                if (! is_int($role['id'] ?? null) || ! is_string($role['name'] ?? null)) {
                    throw new InvalidArgumentException("A role of {$system['short_name']} has no id or name.");
                }
            }
        }

        if (count(array_unique($systemIds)) !== count($systemIds) || count(array_unique($shortNames)) !== count($shortNames) || count(array_unique($roleIds)) !== count($roleIds)) {
            throw new InvalidArgumentException('The file lists a system or role twice.');
        }

        return $systems;
    }

    /**
     * Systems the file doesn't have were retired from the setup; they go with
     * their roles and access, as when removed in Manage Systems.
     *
     * @param  list<array<string, mixed>>  $systems
     */
    private function removeSystemsNotIn(array $systems): void
    {
        $retired = Application::query()->whereNotIn('short_name', array_column($systems, 'short_name'))
            ->withCount('accessGrants')->orderBy('id')->get();

        foreach ($retired as $system) {
            $this->count('systems_removed');
            $this->count('access_removed_with_systems', $system->access_grants_count);
            $system->delete();
        }
    }

    /**
     * Gives every system and role the id it has in the file. Rows are copied
     * to the new id, their references re-pointed and the old row removed, so
     * no foreign key is broken at any step. Everything first moves to
     * temporary ids above all others, so no target id is taken. A role the
     * file doesn't have goes after all of those (and is removed later unless
     * someone holds it).
     *
     * @param  list<array<string, mixed>>  $systems
     */
    private function renumber(array $systems): void
    {
        $existing = Application::query()->with('roles')->orderBy('id')->get();
        $targets = collect($systems)->keyBy('short_name');

        if ($existing->duplicates('short_name')->isNotEmpty()) {
            throw new RuntimeException('Two systems here share the short name '.$existing->duplicates('short_name')->first().'; remove one in Manage Systems first.');
        }

        $plans = $existing->map(fn (Application $system) => [
            'from' => $system->id,
            'to' => $targets[$system->short_name]['id'],
            'roles' => $system->roles->mapWithKeys(fn (ApplicationRole $role) => [
                $role->id => collect($targets[$system->short_name]['roles'])->first(fn (array $fileRole) => $this->sameRole($role, $fileRole))['id'] ?? null,
            ])->all(),
        ]);

        if ($plans->every(fn (array $plan) => $plan['from'] === $plan['to'] && collect($plan['roles'])->every(fn (?int $to, int $from) => $to === $from))) {
            return;
        }

        $nextSystem = max((int) Application::query()->max('id'), (int) $targets->max('id')) + 1;
        $nextRole = max(
            (int) ApplicationRole::query()->max('id'),
            (int) collect($systems)->flatMap(fn (array $system) => array_column($system['roles'], 'id'))->max(),
        ) + 1;

        $parked = [];

        foreach ($plans as $plan) {
            $roles = [];

            foreach ($plan['roles'] as $from => $to) {
                $roles[$from] = $nextRole++;
            }

            $this->move($plan['from'], $nextSystem, $roles);
            $parked[] = ['at' => $nextSystem++, 'temporary' => $roles] + $plan;
        }

        foreach ($parked as $plan) {
            $roles = [];

            foreach ($plan['temporary'] as $from => $temporary) {
                $roles[$temporary] = $plan['roles'][$from] ?? $nextRole++;
            }

            $this->move($plan['at'], $plan['to'], $roles);
        }

        $this->count('systems_renumbered', $plans->filter(fn (array $plan) => $plan['from'] !== $plan['to'])->count());
    }

    /**
     * @param  array<int, int>  $roles  old role id => new role id
     */
    private function move(int $from, int $to, array $roles): void
    {
        $row = (array) DB::table('applications')->where('id', $from)->first();
        DB::table('applications')->insert(['id' => $to] + $row);

        foreach ($roles as $old => $new) {
            $role = (array) DB::table('application_roles')->where('id', $old)->first();
            DB::table('application_roles')->insert(['id' => $new, 'application_id' => $to] + $role);
            DB::table('application_access')->where('application_role_id', $old)
                ->update(['application_id' => $to, 'application_role_id' => $new]);
            DB::table('application_access')->where('designation_previous_role_id', $old)
                ->update(['designation_previous_role_id' => $new]);
        }

        foreach (self::SYSTEM_REFERENCES as $table) {
            DB::table($table)->where('application_id', $from)->update(['application_id' => $to]);
        }

        DB::table('application_roles')->where('application_id', $from)->delete();
        DB::table('applications')->where('id', $from)->delete();
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function applySystem(array $entry): void
    {
        $system = Application::query()->find($entry['id']) ?? new Application;
        $system->forceFill(['id' => $entry['id'], 'organizational_unit_id' => $this->findOffice($entry['office'] ?? null, $entry['short_name'])?->id]
            + collect($entry)->only(self::SYSTEM_FIELDS)->all());
        if (array_key_exists('hub_connected', $entry)) {
            $system->forceFill(['hub_connected_at' => $entry['hub_connected'] ? ($system->hub_connected_at ?? now()) : null]);
        }
        foreach (self::DATABASE_FIELDS as $field) {
            if (blank($system->getAttribute($field)) && filled($entry[$field] ?? null)) {
                $system->setAttribute($field, $entry[$field]);
            }
        }
        $this->countSave($system, 'systems');

        $system->listedUnits()->sync(collect($entry['listed_offices'] ?? [])
            ->map(fn (?array $office) => $this->findOffice($office, $entry['short_name'])?->id)->filter()->all());
        $system->listedCommittees()->sync(collect($entry['listed_committees'] ?? [])
            ->map(fn (string $name) => $this->findCommittee($name, $entry['short_name'])?->id)->filter()->all());

        foreach ($entry['roles'] as $fileRole) {
            $role = (ApplicationRole::query()->find($fileRole['id']) ?? new ApplicationRole)
                ->forceFill(['id' => $fileRole['id'], 'application_id' => $system->id] + collect($fileRole)->only(self::ROLE_FIELDS)->all());
            $this->countSave($role, 'roles');
        }

        $this->syncAccess($system, $entry);
        $this->retireRolesNotIn($system, array_column($entry['roles'], 'id'));
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    private function syncAccess(Application $system, array $entry): void
    {
        $roles = $system->roles()->get();
        $wanted = [];

        foreach ($entry['access'] as $grant) {
            $user = User::query()->where('username', $grant['username'] ?? null)->first();
            $role = $roles->first(fn (ApplicationRole $role) => $role->code === $grant['role'] || $role->name === $grant['role']);

            if (! $user || ! $role) {
                $this->warnings[] = "{$entry['short_name']}: skipped {$grant['username']} ("
                    .(! $user ? 'no account with that username' : "no role \"{$grant['role']}\"").').';

                continue;
            }

            $wanted[$user->id] = [$role, $grant['granted_by'] ?? null];
        }

        foreach ($system->accessGrants()->get() as $grant) {
            if ($grant->via_designation) {
                if (isset($wanted[$grant->user_id])) {
                    $this->warnings[] = "{$entry['short_name']}: kept {$grant->user->username}'s access through an office designation.";
                    unset($wanted[$grant->user_id]);
                }

                continue;
            }

            if (! isset($wanted[$grant->user_id])) {
                $this->count('access_removed');
                $grant->delete();

                continue;
            }

            [$role] = $wanted[$grant->user_id];
            unset($wanted[$grant->user_id]);

            if ($grant->application_role_id !== $role->id) {
                $this->count('access_changed');
                $grant->forceFill(['application_role_id' => $role->id])->save();
            }
        }

        foreach ($wanted as $userId => [$role, $grantedBy]) {
            $this->count('access_granted');
            $system->accessGrants()->forceCreate([
                'user_id' => $userId,
                'application_role_id' => $role->id,
                'granted_by' => $grantedBy ? User::query()->where('username', $grantedBy)->value('id') : null,
            ]);
        }
    }

    /**
     * @param  list<int>  $keep
     */
    private function retireRolesNotIn(Application $system, array $keep): void
    {
        foreach ($system->roles()->whereNotIn('id', $keep)->withCount('accessGrants')->get() as $role) {
            if ($role->access_grants_count === 0) {
                $this->count('roles_removed');
                $role->delete();

                continue;
            }

            $this->count('roles_retired');
            $role->forceFill(['status' => Status::Inactive])->save();
            $this->warnings[] = "{$system->short_name}: role \"{$role->name}\" isn't in the file but is held through an office designation, so it was made inactive instead of removed.";
        }
    }

    /**
     * @param  array<string, mixed>  $fileRole
     */
    private function sameRole(ApplicationRole $role, array $fileRole): bool
    {
        return filled($role->code) && filled($fileRole['code'] ?? null)
            ? $role->code === $fileRole['code']
            : $role->name === $fileRole['name'];
    }

    /**
     * @return array{code: string|null, name: string}|null
     */
    private function office(?OrganizationalUnit $unit): ?array
    {
        return $unit ? ['code' => $unit->code, 'name' => $unit->name] : null;
    }

    /**
     * @param  array{code?: string|null, name?: string}|null  $office
     */
    private function findOffice(?array $office, string $system): ?OrganizationalUnit
    {
        if ($office === null) {
            return null;
        }

        $unit = filled($office['code'] ?? null)
            ? OrganizationalUnit::query()->where('code', $office['code'])->first()
            : OrganizationalUnit::query()->where('name', $office['name'] ?? '')->first();

        if (! $unit) {
            $this->warnings[] = "{$system}: no office ".($office['code'] ?? $office['name'] ?? '?').' here, so it was left out.';
        }

        return $unit;
    }

    private function findCommittee(string $name, string $system): ?Committee
    {
        $committee = Committee::query()->where('name', $name)->orderByDesc('id')->first();

        if (! $committee) {
            $this->warnings[] = "{$system}: no committee \"{$name}\" here yet, so it isn't listed under one. Run the import again after adding it.";
        }

        return $committee;
    }

    /** Saves the row, counting it as created or updated (only if something changed). */
    private function countSave(Application|ApplicationRole $model, string $kind): void
    {
        if (! $model->exists) {
            $this->count("{$kind}_created");
        } elseif ($model->isDirty()) {
            $this->count("{$kind}_updated");
        }

        $model->save();
    }

    private function count(string $key, int $by = 1): void
    {
        $this->counts[$key] = ($this->counts[$key] ?? 0) + $by;
    }
}
