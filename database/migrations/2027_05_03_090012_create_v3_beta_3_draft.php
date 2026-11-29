<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Opens the 3.0.0-beta.3 What's New draft for December 2026, the last
 * pre-release: it gathers December's features, improvements and fixes, is
 * published at month end, and 3.0.0, the public version, follows in
 * January 2027. Work after beta.2 is noted here; a draft that already
 * exists is left alone.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.3';

    public function up(): void
    {
        if (DB::table('changelogs')->where('version', self::VERSION)->exists()) {
            return;
        }

        DB::table('changelogs')->insert([
            'version' => self::VERSION,
            'title' => 'December build: the last beta before the 3.0.0 launch',
            'release_date' => '2026-12-31',
            'status' => 'draft',
            'published_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('changelogs')->where('version', self::VERSION)->where('status', 'draft')->delete();
    }
};
