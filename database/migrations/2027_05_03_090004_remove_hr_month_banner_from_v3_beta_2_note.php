<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The HR dashboard's "this month, step by step" banner was replaced by the
 * same welcome banner as the system administration dashboard, so its lines
 * come out of the 3.0.0-beta.2 What's New draft.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.2';

    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', self::VERSION)->first();

        if (! $changelog) {
            return;
        }

        $removed = DB::table('changelog_items')
            ->where('changelog_id', $changelog->id)
            ->where('description', 'like', 'The HR dashboard\'s banner%')
            ->delete();

        if ($removed > 0) {
            DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // The removed lines described a banner that no longer exists.
    }
};
