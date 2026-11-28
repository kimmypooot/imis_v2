<?php

namespace App\Console\Commands;

use App\Support\SystemAccess\SystemSetup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Saves the system setup (systems, roles and who holds them) to a file that
 * `imis:import-systems` replays on a fresh install. The file names people by
 * username, so it's kept in the private storage folder by default; feed keys
 * are never written to it.
 */
class ExportSystemSetup extends Command
{
    protected $signature = 'imis:export-systems
        {path? : Where to save the file (default: storage/app/private/system-setup.json)}';

    protected $description = 'Save the systems, their roles and access to a file for a fresh install';

    public function handle(SystemSetup $setup): int
    {
        $path = $this->argument('path') ?? storage_path('app/private/system-setup.json');
        $export = $setup->export();

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $this->components->info(sprintf(
            'Saved %d systems, %d roles and %d access grants to %s.',
            count($export['systems']),
            collect($export['systems'])->sum(fn (array $system) => count($system['roles'])),
            collect($export['systems'])->sum(fn (array $system) => count($system['access'])),
            $path,
        ));
        $this->line('Feed keys are not included; set them in Manage Systems after importing.');

        return self::SUCCESS;
    }
}
