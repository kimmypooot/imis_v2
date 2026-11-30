<?php

namespace App\Console\Commands;

use App\Models\Application;
use App\Support\Hub\HubDatabaseUnavailable;
use App\Support\Hub\HubLinkSync;
use Illuminate\Console\Command;

/**
 * Hub Links Sync from the console: the same check and fix as Admin → Hub
 * Links Sync, for every system with a database set (or one, by id, short
 * name or name). Without --apply it only reports.
 */
class SyncHubLinks extends Command
{
    protected $signature = 'imis:sync-hub-links
        {system? : One system, by id, short name or name}
        {--apply : Write the changes (otherwise only report)}';

    protected $description = "Check (and with --apply, fix) connected systems' links to IMIS accounts";

    public function handle(HubLinkSync $sync): int
    {
        $systems = Application::query()->whereNotNull('database_name')->orderBy('name')
            ->when($this->argument('system'), fn ($query, $system) => $query->where(fn ($query) => $query
                ->where('id', ctype_digit((string) $system) ? (int) $system : 0)
                ->orWhere('short_name', $system)
                ->orWhere('name', $system)))
            ->get();

        if ($systems->isEmpty()) {
            $this->error('No system with a database matches. Set one in Admin → Systems → Database.');

            return self::FAILURE;
        }

        $problems = false;

        foreach ($systems as $system) {
            $this->newLine();
            $this->line("<options=bold>== {$system->name}</> ({$system->database_name})");

            try {
                $report = $sync->check($system);
            } catch (HubDatabaseUnavailable $e) {
                $this->error("   {$e->getMessage()}");
                $problems = true;

                continue;
            }

            if ($report['columns'] === []) {
                $this->line('   no IMIS links in this database');
            }

            foreach ($report['columns'] as $column) {
                $this->line('   '.str_pad("{$column['table']}.{$column['column']}", 40)
                    ."{$column['linked']} linked, ".count($column['changes']).' to change, '.count($column['unmatched']).' unmatched'
                    .($column['unnamed'] ? ", {$column['unnamed']} without a name (left as is)" : ''));
                foreach ($column['changes'] as $change) {
                    $this->line("      #{$change['row_id']} {$change['label']}: {$change['old']} -> {$change['new']} (by {$change['how']})");
                }
                foreach ($column['unmatched'] as $row) {
                    $this->line("      #{$row['row_id']} {$row['label']}: {$row['old']} -> ".($row['action'] === 'cleared' ? 'cleared' : 'LEFT AS IS')." ({$row['why']})");
                }
                if ($column['blocked'] !== null) {
                    $this->warn("      NOT CHANGED: {$column['blocked']}");
                    $problems = true;
                }
            }

            if ($report['roles']['changes'] !== []) {
                $this->line('   '.str_pad('users.role (from IMIS)', 40).count($report['roles']['changes']).' to change');
                foreach ($report['roles']['changes'] as $change) {
                    $this->line("      #{$change['row_id']} {$change['label']}: {$change['old']} -> {$change['new']}");
                }
            }

            if ($this->option('apply') && $report['to_change'] > 0) {
                $run = $sync->apply($system, null);
                $this->info("   synced: {$run->changed} changed, {$run->cleared} cleared, {$run->roles_changed} roles changed");
                $problems = $problems || $run->outcome !== 'done';
            }
        }

        $this->newLine();
        $this->line($this->option('apply') ? 'Done. Old values are kept in Admin → Hub Links Sync (Last sync).' : 'Dry run: nothing was changed. Add --apply to write these changes.');

        return $problems ? 2 : self::SUCCESS;
    }
}
