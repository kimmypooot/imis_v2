<?php

/**
 * Re-points the connected systems' links to IMIS after IMIS user ids changed.
 *
 * Every hub system keeps its own copy of a person, linked by `imis_user_id`
 * (Recruitment also links vacancies by `imis_plantilla_item_id`). When IMIS
 * users are renumbered those links point at other people. This script finds
 * each linked row's person in IMIS again (username, then email, then the
 * full name) and writes the current IMIS id back.
 *
 * It connects to each database with the credentials in that system's own
 * .env, so it works when every system has its own database user.
 *
 * Usage (from any folder, PHP 8.1+ with pdo_mysql):
 *
 *   php relink-hub-users.php --imis=/path/to/new-imis/.env \
 *       --app=/path/to/proctad/.env --app=/path/to/csc-tims/.env ... \
 *       [--map="Full Name=username"] [--apply]
 *
 * Without --apply it only reports. With --apply it first writes a CSV of
 * every value it changes (relink-backup-<time>.csv, next to this script) so
 * the change can be undone, then updates each table in its own transaction.
 * Running it again after a successful run changes nothing.
 *
 * Rows it cannot match are cleared when the column allows it (no link is
 * safer than a link to someone else); when the column does not, that table
 * is left untouched and reported, and --map can name the person.
 */
const DEFAULT_MAP = [
    // HUMANS action officer whose name is spelled differently in IMIS.
    'Don Mark D. Delos Reyes' => 'dddelosreyes',
];

$options = getopt('', ['imis:', 'app:', 'map:', 'apply', 'help']);

if (isset($options['help']) || empty($options['imis']) || empty($options['app'])) {
    fwrite(STDERR, "Usage: php relink-hub-users.php --imis=<IMIS .env> --app=<system .env> [--app=...] [--map=\"Name=username\"] [--apply]\n");
    exit(1);
}

$apply = isset($options['apply']);
$apps = (array) $options['app'];
$map = DEFAULT_MAP;
foreach ((array) ($options['map'] ?? []) as $pair) {
    [$from, $to] = array_map('trim', explode('=', $pair, 2) + [1 => '']);
    if ($from === '' || $to === '') {
        fail("--map needs \"Name=username\", got \"{$pair}\".");
    }
    $map[$from] = $to;
}

function fail(string $message): never
{
    fwrite(STDERR, "Error: {$message}\n");
    exit(1);
}

/** @return array<string, string> */
function readEnv(string $path): array
{
    if (! is_file($path)) {
        fail("No .env at {$path}.");
    }

    $values = [];
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#' || ! str_contains($line, '=')) {
            continue;
        }
        [$key, $value] = explode('=', $line, 2);
        $value = trim($value);
        if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
            $value = substr($value, 1, -1);
        } else {
            $value = trim(preg_replace('/\s+#.*$/', '', $value));
        }
        $values[trim(preg_replace('/^export\s+/', '', $key))] = $value;
    }

    return $values;
}

/** @return array{0: PDO, 1: string} */
function connect(string $envPath): array
{
    $env = readEnv($envPath);
    $database = $env['DB_DATABASE'] ?? '';
    if ($database === '' || ($env['DB_CONNECTION'] ?? 'mysql') !== 'mysql' && ($env['DB_CONNECTION'] ?? '') !== 'mariadb') {
        fail("{$envPath} does not name a MySQL/MariaDB database.");
    }

    $dsn = ! empty($env['DB_SOCKET'])
        ? "mysql:unix_socket={$env['DB_SOCKET']};dbname={$database};charset=utf8mb4"
        : 'mysql:host='.($env['DB_HOST'] ?? '127.0.0.1').';port='.($env['DB_PORT'] ?? '3306').";dbname={$database};charset=utf8mb4";

    try {
        $pdo = new PDO($dsn, $env['DB_USERNAME'] ?? '', $env['DB_PASSWORD'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $e) {
        fail("Cannot connect to {$database} ({$envPath}): {$e->getMessage()}");
    }

    return [$pdo, $database];
}

function normalizeName(?string $name): string
{
    return strtolower(preg_replace('/[^a-z]/i', '', (string) $name));
}

function columns(PDO $pdo, string $table): array
{
    $statement = $pdo->prepare('SELECT column_name AS c, is_nullable AS n FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ?');
    $statement->execute([$table]);

    return array_column($statement->fetchAll(), 'n', 'c');
}

// ---- IMIS: who is who now -------------------------------------------------

[$imis, $imisName] = connect($options['imis']);
echo "IMIS database: {$imisName}\n";

$byUsername = $byEmail = $emailCount = $byName = [];
foreach ($imis->query('SELECT id, username, email, name, first_name, middle_name, last_name FROM users') as $user) {
    if ($user['username'] !== null && $user['username'] !== '') {
        $byUsername[strtolower($user['username'])] = (int) $user['id'];
    }
    if ($user['email'] !== null && $user['email'] !== '') {
        $email = strtolower($user['email']);
        $byEmail[$email] = (int) $user['id'];
        $emailCount[$email] = ($emailCount[$email] ?? 0) + 1;
    }
    $initial = $user['middle_name'] ? substr(trim($user['middle_name']), 0, 1) : '';
    foreach ([
        $user['name'],
        "{$user['first_name']} {$initial} {$user['last_name']}",
        "{$user['first_name']} {$user['middle_name']} {$user['last_name']}",
        "{$user['first_name']} {$user['last_name']}",
    ] as $name) {
        if (normalizeName($name) !== '') {
            $byName[normalizeName($name)][(int) $user['id']] = true;
        }
    }
}
// An email shared by two IMIS accounts names nobody.
$byEmail = array_filter($byEmail, fn ($id, $email) => $emailCount[$email] === 1, ARRAY_FILTER_USE_BOTH);

$itemsByNumber = [];
foreach ($imis->query('SELECT id, item_number FROM plantilla_items WHERE item_number IS NOT NULL') as $item) {
    $itemsByNumber[strtoupper(trim($item['item_number']))] = (int) $item['id'];
}

/**
 * The person's current IMIS id, and how they were found.
 *
 * @return array{0: ?int, 1: string}
 */
function findPerson(array $row, array $map, array $byUsername, array $byEmail, array $byName): array
{
    foreach (['username', 'email', 'name'] as $key) {
        $value = trim((string) ($row[$key] ?? ''));
        if ($value !== '' && isset($map[$value])) {
            $target = strtolower($map[$value]);

            return [$byUsername[$target] ?? $byEmail[$target] ?? null, 'map'];
        }
    }

    $username = strtolower(trim((string) ($row['username'] ?? '')));
    if ($username !== '' && isset($byUsername[$username])) {
        return [$byUsername[$username], 'username'];
    }

    $email = strtolower(trim((string) ($row['email'] ?? '')));
    if ($email !== '' && isset($byEmail[$email])) {
        return [$byEmail[$email], 'email'];
    }

    // Per-office legacy accounts ("rbuy-samar") were merged into one person ("rbuy").
    if ($username !== '' && str_contains($username, '-')) {
        $base = strstr($username, '-', true);
        if (isset($byUsername[$base])) {
            return [$byUsername[$base], 'merged account'];
        }
    }

    $candidates = array_keys($byName[normalizeName($row['name'] ?? '')] ?? []);
    if (count($candidates) === 1) {
        return [$candidates[0], 'name'];
    }

    return [null, count($candidates) > 1 ? 'name matches several people' : 'not found'];
}

// ---- Each connected system ------------------------------------------------

$backupRows = [];
$plans = [];
$problems = 0;

foreach ($apps as $envPath) {
    [$pdo, $database] = connect($envPath);
    echo "\n== {$database} ({$envPath})\n";

    $statement = $pdo->query("SELECT table_name AS t, column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name IN ('imis_user_id', 'imis_plantilla_item_id') ORDER BY table_name");
    $links = $statement->fetchAll();
    if (! $links) {
        echo "   no IMIS links in this database\n";
    }

    foreach ($links as $link) {
        $table = $link['t'];
        $column = $link['c'];
        $cols = columns($pdo, $table);
        $nullable = ($cols[$column] ?? 'NO') === 'YES';
        $select = array_values(array_intersect(['id', 'username', 'email', 'name', 'plantilla_no'], array_keys($cols)));

        if (! in_array('id', $select, true)) {
            echo "   {$table}.{$column}: no id column, skipped\n";
            $problems++;

            continue;
        }

        $rows = $pdo->query('SELECT `'.implode('`, `', $select)."`, `{$column}` AS old_id FROM `{$table}` WHERE `{$column}` IS NOT NULL")->fetchAll();
        $changes = [];
        $unmatched = [];

        foreach ($rows as $row) {
            if ($column === 'imis_plantilla_item_id') {
                $number = strtoupper(trim((string) ($row['plantilla_no'] ?? '')));
                [$new, $how] = isset($itemsByNumber[$number]) ? [$itemsByNumber[$number], 'item number'] : [null, 'item number not found'];
                $label = $row['plantilla_no'] ?? "#{$row['id']}";
            } else {
                [$new, $how] = findPerson($row, $map, $byUsername, $byEmail, $byName);
                $label = $row['username'] ?? $row['email'] ?? $row['name'] ?? "#{$row['id']}";
            }

            if ($new === null) {
                $unmatched[] = ['id' => (int) $row['id'], 'old' => (int) $row['old_id'], 'label' => $label, 'why' => $how];
            } elseif ((int) $row['old_id'] !== $new) {
                $changes[] = ['id' => (int) $row['id'], 'old' => (int) $row['old_id'], 'new' => $new, 'label' => $label, 'how' => $how];
            }
        }

        echo '   '.str_pad("{$table}.{$column}", 40).count($rows).' linked, '.count($changes).' to change, '.count($unmatched)." unmatched\n";
        foreach ($changes as $change) {
            echo "      #{$change['id']} {$change['label']}: {$change['old']} -> {$change['new']} (by {$change['how']})\n";
        }
        foreach ($unmatched as $row) {
            echo "      #{$row['id']} {$row['label']}: {$row['old']} -> ".($nullable ? 'cleared' : 'LEFT AS IS')." ({$row['why']})\n";
        }

        // Two rows ending on one IMIS id would break a unique index and means two accounts for one person.
        $finalIds = array_count_values(array_merge(
            array_column($changes, 'new'),
            array_map(fn ($row) => (int) $row['old_id'], array_filter($rows, fn ($row) => ! in_array((int) $row['id'], array_merge(array_column($changes, 'id'), array_column($unmatched, 'id')), true)))
        ));
        $duplicates = array_keys(array_filter($finalIds, fn ($count) => $count > 1));
        $blocked = null;
        if ($duplicates && $table !== 'action_officers') {
            $blocked = 'two rows would point to the same IMIS id ('.implode(', ', $duplicates).')';
        } elseif ($unmatched && ! $nullable) {
            $blocked = 'unmatched rows and the column cannot be empty; name them with --map';
        }

        if ($blocked) {
            echo "      NOT CHANGED: {$blocked}\n";
            $problems++;

            continue;
        }

        if ($changes || $unmatched) {
            $plans[] = compact('pdo', 'database', 'table', 'column', 'changes', 'unmatched');
        }
    }
}

if (! $apply) {
    echo "\nDry run: nothing was changed. Add --apply to write these changes.\n";
    exit($problems ? 2 : 0);
}

if (! $plans) {
    echo "\nNothing to change.\n";
    exit($problems ? 2 : 0);
}

// ---- Apply ----------------------------------------------------------------

$backup = __DIR__.'/relink-backup-'.date('Ymd-His').'.csv';
$handle = fopen($backup, 'w') ?: fail("Cannot write {$backup}.");
fputcsv($handle, ['database', 'table', 'column', 'row_id', 'old_value', 'new_value'], escape: '');
foreach ($plans as $plan) {
    foreach ($plan['changes'] as $change) {
        fputcsv($handle, [$plan['database'], $plan['table'], $plan['column'], $change['id'], $change['old'], $change['new']], escape: '');
    }
    foreach ($plan['unmatched'] as $row) {
        fputcsv($handle, [$plan['database'], $plan['table'], $plan['column'], $row['id'], $row['old'], ''], escape: '');
    }
}
fclose($handle);
echo "\nBackup of the old values: {$backup}\n";

foreach ($plans as $plan) {
    ['pdo' => $pdo, 'table' => $table, 'column' => $column] = $plan;
    $update = $pdo->prepare("UPDATE `{$table}` SET `{$column}` = ? WHERE id = ?");

    try {
        $pdo->beginTransaction();
        // Park new values above any real id first, so a unique index never sees two equal values mid-way.
        foreach ($plan['changes'] as $change) {
            $update->execute([$change['new'] + 100000000, $change['id']]);
        }
        foreach ($plan['changes'] as $change) {
            $update->execute([$change['new'], $change['id']]);
        }
        foreach ($plan['unmatched'] as $row) {
            $update->execute([null, $row['id']]);
        }
        $pdo->commit();
        echo "   {$plan['database']}.{$table}.{$column}: updated\n";
    } catch (Throwable $e) {
        $pdo->rollBack();
        echo "   {$plan['database']}.{$table}.{$column}: FAILED, nothing changed in this table ({$e->getMessage()})\n";
        $problems++;
    }
}

echo $problems ? "\nDone with problems; see above.\n" : "\nDone.\n";
exit($problems ? 2 : 0);
