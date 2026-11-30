<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Publishes 3.0.0-beta.2, the November 2026 pre-release, at month end
 * (the plan in CLAUDE.md: one pre-release a month until the 3.0.0 launch).
 * Staff see it once under What's New, and it becomes the version shown at
 * the foot of the sign-in page. Only a draft is published; one already
 * published (or unpublished on purpose under Admin → Changelog) is left alone.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.2';

    public function up(): void
    {
        DB::table('changelogs')
            ->where('version', self::VERSION)
            ->where('status', 'draft')
            ->whereNull('published_at')
            ->update([
                'status' => 'published',
                'release_date' => '2026-11-30',
                'published_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        DB::table('changelogs')->where('version', self::VERSION)->update(['status' => 'draft', 'published_at' => null, 'updated_at' => now()]);
    }
};
