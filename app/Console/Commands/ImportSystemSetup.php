<?php

namespace App\Console\Commands;

use App\Support\SystemAccess\SystemSetup;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use InvalidArgumentException;
use JsonException;
use RuntimeException;

/**
 * Makes this database's systems, roles and access match a file saved by
 * `imis:export-systems`. Meant for a fresh install, right after
 * `imis:import-legacy`: systems the file doesn't have are removed with their
 * access, and access granted here since is replaced. Shows what it would do
 * unless `--apply` is given.
 */
class ImportSystemSetup extends Command
{
    protected $signature = 'imis:import-systems
        {path : The file saved by imis:export-systems}
        {--apply : Make the changes (otherwise only shows what would change)}';

    protected $description = 'Set up the systems, their roles and access from a file saved by imis:export-systems';

    public function handle(SystemSetup $setup): int
    {
        $path = (string) $this->argument('path');

        if (! is_file($path)) {
            $this->error("No file at {$path}.");

            return self::FAILURE;
        }

        try {
            $report = $setup->import(json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR), (bool) $this->option('apply'));
        } catch (JsonException) {
            $this->error('The file is not valid JSON.');

            return self::FAILURE;
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        foreach ($report['warnings'] as $warning) {
            $this->warn($warning);
        }

        if ($report['counts'] === []) {
            $this->components->info('The systems here already match the file.');

            return self::SUCCESS;
        }

        $this->table(['Change', 'Count'], collect($report['counts'])
            ->map(fn (int $count, string $key) => [Str::ucfirst(str_replace('_', ' ', $key)), $count])->values());

        if (! $this->option('apply')) {
            $this->components->info('Nothing was changed. Run again with --apply to make these changes.');

            return self::SUCCESS;
        }

        $this->components->info('System setup imported.');
        $this->line('Next: php artisan imis:sync-office-admins, then (with the legacy bridge on) php artisan imis:sync-legacy.');

        return self::SUCCESS;
    }
}
