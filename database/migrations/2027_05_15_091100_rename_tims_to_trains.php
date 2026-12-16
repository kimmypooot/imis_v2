<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Training Information Management System (TIMS) is now TRAINS, the
 * Training Information System. Only the directory entry's name changes; its
 * id, roles, feed key and URL stay, and so do TIMS_API_TOKEN and the
 * /api/v1/tims routes. A name an admin has already edited is kept. Noted in
 * 3.0.0-beta.3's What's New while it is still a draft.
 */
return new class extends Migration
{
    private const NOTE = 'TIMS is now TRAINS, the Training Information System. Its entry in the Systems Directory carries the new name.';

    public function up(): void
    {
        DB::table('applications')
            ->where('short_name', 'TIMS')
            ->update(['short_name' => 'TRAINS', 'updated_at' => now()]);

        DB::table('applications')
            ->where('short_name', 'TRAINS')
            ->where('name', 'Training Information Management System')
            ->update(['name' => 'Training Information System', 'updated_at' => now()]);

        $changelog = DB::table('changelogs')->where('version', '3.0.0-beta.3')->where('status', 'draft')->first();

        if (! $changelog || DB::table('changelog_items')->where('changelog_id', $changelog->id)->where('description', self::NOTE)->exists()) {
            return;
        }

        DB::table('changelog_items')->insert([
            'changelog_id' => $changelog->id,
            'type' => 'improvement',
            'description' => self::NOTE,
            'sort_order' => (int) DB::table('changelog_items')->where('changelog_id', $changelog->id)->max('sort_order') + 1,
        ]);
    }

    public function down(): void
    {
        DB::table('applications')->where('short_name', 'TRAINS')->update(['short_name' => 'TIMS', 'name' => 'Training Information Management System']);
    }
};
