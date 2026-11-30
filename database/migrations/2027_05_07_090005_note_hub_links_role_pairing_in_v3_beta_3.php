<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hub Links Sync now sets roles from IMIS too: rewords its 3.0.0-beta.3 What's New
 * item while the release is still a draft. A published release keeps its notes.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.3';

    private const BEFORE = 'Super Administrators can check and fix each connected system\'s links to IMIS accounts from Admin → Hub Links Sync, for example after accounts are renumbered or a system\'s database is imported. The old values are kept and can be downloaded.';

    private const AFTER = 'Super Administrators can check and fix each connected system\'s links to IMIS accounts from Admin → Hub Links Sync, for example after accounts are renumbered or a system\'s database is imported. Each person\'s role in the system is set to their role in IMIS System Access too. The old values are kept and can be downloaded.';

    public function up(): void
    {
        $this->reword(self::BEFORE, self::AFTER);
    }

    public function down(): void
    {
        $this->reword(self::AFTER, self::BEFORE);
    }

    private function reword(string $from, string $to): void
    {
        $changelog = DB::table('changelogs')->where('version', self::VERSION)->where('status', 'draft')->first();

        if ($changelog) {
            DB::table('changelog_items')->where('changelog_id', $changelog->id)->where('description', $from)->update(['description' => $to]);
        }
    }
};
