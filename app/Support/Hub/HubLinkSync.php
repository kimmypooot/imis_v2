<?php

namespace App\Support\Hub;

use App\Enums\AuditEvent;
use App\Models\Application;
use App\Models\HubLinkNameOverride;
use App\Models\HubLinkSyncRun;
use App\Models\PlantillaItem;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Database\Connection;
use Throwable;

/**
 * Keeps a connected system's links to IMIS in step with IMIS.
 *
 * Every hub system keeps its own copy of a person, linked by `imis_user_id`
 * (Recruitment also links vacancies by `imis_plantilla_item_id`), and some
 * record who did something in `<stem>_imis_id` beside that person's name
 * (`<stem>` or `<stem>_name`). When IMIS ids change those links point at
 * other people. check() finds each linked row's person in IMIS again and
 * reports what would change; apply() runs a fresh check and writes it,
 * keeping every old value.
 *
 * A person is found by username, then email (only one IMIS account has it),
 * then a merged per-office account (`rbuy-samar` → `rbuy`), then the full
 * name (only one IMIS person has it); overrides ("this name is that
 * username") come first. `_imis_id` columns go by the name beside them, and
 * a value with no name is left as it is. A row nobody matches is cleared
 * when the column allows it (no link is safer than a link to someone else);
 * otherwise the column is left untouched and reported.
 *
 * Roles follow the links. A system copies each person's role from their IMIS
 * System Access grant when they sign in, so a remapped row would keep the
 * role of whoever it used to point at until then. The role of each linked
 * `users` row is set to its person's IMIS grant, spelled as the system spells
 * it (`field-office` for `field_office`). A person with no IMIS role is left
 * as they are: some systems give a default role then, which IMIS can't know.
 */
class HubLinkSync
{
    /** Parks new values above any real id so a unique index never sees two equal values mid-way. */
    private const PARK_OFFSET = 100000000;

    /** Columns where several rows may rightly point at one person. */
    private const SHARED_TABLES = ['action_officers'];

    /**
     * @var array{username: array<string, int>, email: array<string, int>, name: array<string, array<int, true>>, items: array<string, int>, overrides: array<string, string>}|null
     */
    private ?array $imis = null;

    public function __construct(
        private readonly HubDatabase $databases,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * What a sync would change, changing nothing.
     *
     * @return array{columns: list<array{table: string, column: string, linked: int, changes: list<array{row_id: int, label: string, old: int, new: int, how: string}>, unmatched: list<array{row_id: int, label: string, old: int, why: string, action: string}>, unnamed: int, blocked: ?string}>, roles: array{changes: list<array{row_id: int, label: string, user_id: int, old: string, new: string}>, ungranted: int}, to_change: int}
     *
     * @throws HubDatabaseUnavailable
     */
    public function check(Application $application): array
    {
        $connection = $this->databases->connection($application);

        try {
            $columns = [];
            foreach ($this->linkColumns($connection) as [$table, $column, $nullable, $columnNames]) {
                $columns[] = $this->checkColumn($connection, $table, $column, $nullable, $columnNames);
            }
            $roles = $this->checkRoles($connection, $application, $columns);
        } finally {
            $this->databases->forget($application);
        }

        $toChange = 0;
        foreach ($columns as $column) {
            if ($column['blocked'] === null) {
                $toChange += count($column['changes']) + count(array_filter($column['unmatched'], fn ($row) => $row['action'] === 'cleared'));
            }
        }

        return ['columns' => $columns, 'roles' => $roles, 'to_change' => $toChange + count($roles['changes'])];
    }

    /**
     * Runs a fresh check and writes it; blocked columns are left alone.
     *
     * @throws HubDatabaseUnavailable
     */
    public function apply(Application $application, ?User $actor): HubLinkSyncRun
    {
        $report = $this->check($application);
        $connection = $this->databases->connection($application);

        $run = HubLinkSyncRun::create([
            'application_id' => $application->id,
            'user_id' => $actor?->id,
            'outcome' => 'done',
        ]);
        $changed = $cleared = $blocked = 0;
        $failed = false;

        try {
            foreach ($report['columns'] as $column) {
                if ($column['blocked'] !== null) {
                    $blocked++;

                    continue;
                }

                $clears = array_values(array_filter($column['unmatched'], fn ($row) => $row['action'] === 'cleared'));
                if ($column['changes'] === [] && $clears === []) {
                    continue;
                }

                try {
                    $this->write($connection, $column['table'], $column['column'], $column['changes'], $clears);
                } catch (Throwable $e) {
                    report($e);
                    $failed = true;

                    continue;
                }

                $records = [];
                foreach ($column['changes'] as $change) {
                    $records[] = [$change['row_id'], $change['old'], $change['new'], $change['label']];
                }
                foreach ($clears as $row) {
                    $records[] = [$row['row_id'], $row['old'], null, $row['label']];
                }
                $run->changes()->createMany(array_map(fn ($record) => [
                    'table_name' => $column['table'],
                    'column_name' => $column['column'],
                    'row_id' => $record[0],
                    'old_value' => $record[1],
                    'new_value' => $record[2],
                    'label' => mb_substr($record[3], 0, 255),
                ], $records));

                $changed += count($column['changes']);
                $cleared += count($clears);
            }

            $rolesChanged = 0;
            if ($report['roles']['changes'] !== []) {
                try {
                    $connection->transaction(function () use ($connection, $report) {
                        foreach ($report['roles']['changes'] as $change) {
                            $connection->table('users')->where('id', $change['row_id'])->update(['role' => $change['new']]);
                        }
                    });

                    // Roles are words, not ids: the old and new role are in the label.
                    $run->changes()->createMany(array_map(fn ($change) => [
                        'table_name' => 'users',
                        'column_name' => 'role',
                        'row_id' => $change['row_id'],
                        'label' => mb_substr("{$change['label']}: {$change['old']} → {$change['new']}", 0, 255),
                    ], $report['roles']['changes']));
                    $rolesChanged = count($report['roles']['changes']);
                } catch (Throwable $e) {
                    report($e);
                    $failed = true;
                }
            }
        } finally {
            $this->databases->forget($application);
        }

        $run->update([
            'changed' => $changed,
            'cleared' => $cleared,
            'roles_changed' => $rolesChanged,
            'blocked' => $blocked,
            'outcome' => $blocked || $failed ? 'problems' : 'done',
        ]);

        $this->audit->recordFor($actor, AuditEvent::HubLinksSynced, "Synced {$application->name}'s links to IMIS", $application, [
            'changed' => $changed,
            'cleared' => $cleared,
            'roles_changed' => $rolesChanged,
            'blocked' => $blocked,
            'failed' => $failed,
        ]);

        return $run;
    }

    /**
     * Each linked person's role in the system against their IMIS grant. The
     * person is the one the `users.imis_user_id` check found, so a row that
     * is about to be remapped takes its new person's role.
     *
     * @param  list<array<string, mixed>>  $columns  the link columns' checks
     * @return array{changes: list<array{row_id: int, label: string, user_id: int, old: string, new: string}>, ungranted: int}
     */
    private function checkRoles(Connection $connection, Application $application, array $columns): array
    {
        $result = ['changes' => [], 'ungranted' => 0];
        $links = collect($columns)->first(fn ($column) => $column['table'] === 'users' && $column['column'] === 'imis_user_id');
        $columnNames = $links ? $connection->getSchemaBuilder()->getColumnListing('users') : [];

        if (! $links || $links['blocked'] !== null || ! in_array('role', $columnNames, true)) {
            return $result;
        }

        $moved = array_column($links['changes'], 'new', 'row_id');
        $unmatched = array_flip(array_column($links['unmatched'], 'row_id'));
        $grants = $application->accessGrants()->with('role:id,code')->get()->mapWithKeys(fn ($access) => [$access->user_id => $access->role?->code]);
        $select = array_values(array_intersect(['id', 'username', 'email', 'name', 'imis_user_id', 'role'], $columnNames));
        $rows = $connection->table('users')->whereNotNull('imis_user_id')->orderBy('id')->get($select);
        $spellings = $rows->pluck('role')->filter()->map(fn ($role) => (string) $role)->unique()->all();

        foreach ($rows as $row) {
            $row = (array) $row;
            $rowId = (int) $row['id'];
            if (isset($unmatched[$rowId])) {
                continue;
            }

            $code = $grants->get($moved[$rowId] ?? (int) $row['imis_user_id']);
            if ($code === null) {
                $result['ungranted']++;

                continue;
            }

            $current = (string) ($row['role'] ?? '');
            $new = $this->spelledAsSystem($code, $spellings);
            if ($current === $new) {
                continue;
            }

            $result['changes'][] = [
                'row_id' => $rowId,
                'label' => (string) ($row['username'] ?? $row['email'] ?? $row['name'] ?? "#{$rowId}"),
                'user_id' => $moved[$rowId] ?? (int) $row['imis_user_id'],
                'old' => $current === '' ? 'no role' : $current,
                'new' => $new,
            ];
        }

        return $result;
    }

    /**
     * An IMIS role code as the system writes it: some systems use a hyphen
     * where IMIS has an underscore (or the other way round).
     *
     * @param  list<string>  $spellings  the roles the system's rows already hold
     */
    private function spelledAsSystem(string $code, array $spellings): string
    {
        foreach ([strtr($code, '_', '-'), strtr($code, '-', '_')] as $variant) {
            if ($variant !== $code && in_array($variant, $spellings, true) && ! in_array($code, $spellings, true)) {
                return $variant;
            }
        }

        return $code;
    }

    /**
     * @param  list<array{row_id: int, new: int}>  $changes
     * @param  list<array{row_id: int}>  $clears
     */
    private function write(Connection $connection, string $table, string $column, array $changes, array $clears): void
    {
        $connection->transaction(function () use ($connection, $table, $column, $changes, $clears) {
            $query = fn (int $id) => $connection->table($table)->where('id', $id);

            foreach ($changes as $change) {
                $query($change['row_id'])->update([$column => $change['new'] + self::PARK_OFFSET]);
            }
            foreach ($changes as $change) {
                $query($change['row_id'])->update([$column => $change['new']]);
            }
            foreach ($clears as $row) {
                $query($row['row_id'])->update([$column => null]);
            }
        });
    }

    /**
     * Every IMIS link column in the system's database.
     *
     * @return list<array{0: string, 1: string, 2: bool, 3: list<string>}> table, column, nullable, all column names
     */
    private function linkColumns(Connection $connection): array
    {
        $schema = $connection->getSchemaBuilder();
        $tables = $schema->getTables($connection->getDriverName() === 'sqlite' ? null : $connection->getDatabaseName());
        $links = [];

        foreach (array_column($tables, 'name') as $table) {
            $columns = $schema->getColumns($table);
            $names = array_column($columns, 'name');

            foreach ($columns as $column) {
                $name = $column['name'];
                if (in_array($name, ['imis_user_id', 'imis_plantilla_item_id'], true) || str_ends_with($name, '_imis_id')) {
                    $links[] = [$table, $name, (bool) $column['nullable'], $names];
                }
            }
        }

        usort($links, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return $links;
    }

    /**
     * @param  list<string>  $columnNames
     * @return array{table: string, column: string, linked: int, changes: list<array{row_id: int, label: string, old: int, new: int, how: string}>, unmatched: list<array{row_id: int, label: string, old: int, why: string, action: string}>, unnamed: int, blocked: ?string}
     */
    private function checkColumn(Connection $connection, string $table, string $column, bool $nullable, array $columnNames): array
    {
        $result = ['table' => $table, 'column' => $column, 'linked' => 0, 'changes' => [], 'unmatched' => [], 'unnamed' => 0, 'blocked' => null];

        if (! in_array('id', $columnNames, true)) {
            $result['blocked'] = 'This table has no id column.';

            return $result;
        }

        $byNameOnly = ! in_array($column, ['imis_user_id', 'imis_plantilla_item_id'], true);
        $nameColumn = null;
        if ($byNameOnly) {
            $stem = substr($column, 0, -strlen('_imis_id'));
            $nameColumn = array_values(array_intersect([$stem, "{$stem}_name"], $columnNames))[0] ?? null;
            $select = array_values(array_filter(['id', $nameColumn]));
        } else {
            $select = array_values(array_intersect(['id', 'username', 'email', 'name', 'plantilla_no'], $columnNames));
        }

        $rows = $connection->table($table)->whereNotNull($column)->get([...$select, "{$column} as old_id"]);
        $result['linked'] = $rows->count();
        $finalIds = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $old = (int) $row['old_id'];

            if ($byNameOnly) {
                $label = trim((string) ($nameColumn ? $row[$nameColumn] : ''));
                if ($label === '') {
                    $result['unnamed']++;

                    continue;
                }
                [$new, $how] = $this->findPerson(['name' => $label]);
            } elseif ($column === 'imis_plantilla_item_id') {
                $number = strtoupper(trim((string) ($row['plantilla_no'] ?? '')));
                [$new, $how] = isset($this->imis()['items'][$number]) ? [$this->imis()['items'][$number], 'item number'] : [null, 'item number not found'];
                $label = (string) ($row['plantilla_no'] ?? "#{$row['id']}");
            } else {
                [$new, $how] = $this->findPerson($row);
                $label = (string) ($row['username'] ?? $row['email'] ?? $row['name'] ?? "#{$row['id']}");
            }

            if ($new === null) {
                $result['unmatched'][] = ['row_id' => (int) $row['id'], 'label' => $label, 'old' => $old, 'why' => $how, 'action' => $nullable ? 'cleared' : 'left'];

                continue;
            }

            $finalIds[] = $new;
            if ($new !== $old) {
                $result['changes'][] = ['row_id' => (int) $row['id'], 'label' => $label, 'old' => $old, 'new' => $new, 'how' => $how];
            }
        }

        $duplicates = array_keys(array_filter(array_count_values($finalIds), fn ($count) => $count > 1));
        if ($duplicates && ! $byNameOnly && ! in_array($table, self::SHARED_TABLES, true)) {
            $result['blocked'] = 'Two rows would point to the same IMIS person ('.implode(', ', $duplicates).'). Fix the duplicate account in the system first.';
        } elseif (! $nullable && array_filter($result['unmatched'])) {
            $result['blocked'] = 'Some rows match nobody in IMIS and this column cannot be empty. Add a name override for them.';
        }

        return $result;
    }

    /**
     * The person's current IMIS id, and how they were found.
     *
     * @param  array<string, mixed>  $row
     * @return array{0: ?int, 1: string}
     */
    private function findPerson(array $row): array
    {
        $imis = $this->imis();

        foreach (['username', 'email', 'name'] as $key) {
            $value = trim((string) ($row[$key] ?? ''));
            if ($value !== '' && isset($imis['overrides'][$value])) {
                $target = strtolower($imis['overrides'][$value]);

                return [$imis['username'][$target] ?? $imis['email'][$target] ?? null, 'map'];
            }
        }

        $username = strtolower(trim((string) ($row['username'] ?? '')));
        if ($username !== '' && isset($imis['username'][$username])) {
            return [$imis['username'][$username], 'username'];
        }

        $email = strtolower(trim((string) ($row['email'] ?? '')));
        if ($email !== '' && isset($imis['email'][$email])) {
            return [$imis['email'][$email], 'email'];
        }

        if ($username !== '' && str_contains($username, '-')) {
            $base = strstr($username, '-', true);
            if (isset($imis['username'][$base])) {
                return [$imis['username'][$base], 'merged account'];
            }
        }

        $candidates = array_keys($imis['name'][$this->normalizeName($row['name'] ?? null)] ?? []);
        if (count($candidates) === 1) {
            return [$candidates[0], 'name'];
        }

        return [null, count($candidates) > 1 ? 'name matches several people' : 'not found'];
    }

    /**
     * Who is who in IMIS now, loaded once per instance.
     *
     * @return array{username: array<string, int>, email: array<string, int>, name: array<string, array<int, true>>, items: array<string, int>, overrides: array<string, string>}
     */
    private function imis(): array
    {
        if ($this->imis !== null) {
            return $this->imis;
        }

        $byUsername = $byEmail = $emailCount = $byName = [];
        foreach (User::query()->get(['id', 'username', 'email', 'name', 'first_name', 'middle_name', 'last_name']) as $user) {
            if (filled($user->username)) {
                $byUsername[strtolower($user->username)] = $user->id;
            }
            if (filled($user->email)) {
                $email = strtolower($user->email);
                $byEmail[$email] = $user->id;
                $emailCount[$email] = ($emailCount[$email] ?? 0) + 1;
            }
            $initial = $user->middle_name ? substr(trim($user->middle_name), 0, 1) : '';
            foreach ([
                $user->name,
                "{$user->first_name} {$initial} {$user->last_name}",
                "{$user->first_name} {$user->middle_name} {$user->last_name}",
                "{$user->first_name} {$user->last_name}",
            ] as $name) {
                if ($this->normalizeName($name) !== '') {
                    $byName[$this->normalizeName($name)][$user->id] = true;
                }
            }
        }

        $items = [];
        foreach (PlantillaItem::query()->whereNotNull('item_number')->get(['id', 'item_number']) as $item) {
            $items[strtoupper(trim($item->item_number))] = $item->id;
        }

        return $this->imis = [
            'username' => $byUsername,
            // An email two IMIS accounts share names nobody.
            'email' => array_filter($byEmail, fn ($id, $email) => $emailCount[$email] === 1, ARRAY_FILTER_USE_BOTH),
            'name' => $byName,
            'items' => $items,
            'overrides' => HubLinkNameOverride::asMap(),
        ];
    }

    private function normalizeName(?string $name): string
    {
        return strtolower(preg_replace('/[^a-z]/i', '', (string) $name));
    }
}
