<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PDS signing and HR verification are gone: removes the `pds.verify`
 * permission and notes the change in 3.0.0-beta.3's What's New (the December
 * draft). Submitted copies in `pds_submissions` are kept.
 */
return new class extends Migration
{
    private const ITEM = 'The Personal Data Sheet no longer needs to be signed in IMIS or verified by HR. Keep it current and print it or download it as Excel; you sign and take the oath on paper.';

    public function up(): void
    {
        DB::table('permissions')->where('name', 'pds.verify')->delete();

        $changelog = DB::table('changelogs')->where('version', '3.0.0-beta.3')->where('status', 'draft')->first();

        if (! $changelog || DB::table('changelog_items')->where('changelog_id', $changelog->id)->where('description', self::ITEM)->exists()) {
            return;
        }

        DB::table('changelog_items')->insert([
            'changelog_id' => $changelog->id,
            'type' => 'improvement',
            'description' => self::ITEM,
            'sort_order' => (int) DB::table('changelog_items')->where('changelog_id', $changelog->id)->max('sort_order') + 1,
        ]);
        DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
    }

    public function down(): void
    {
        // The permission is no longer defined, and published notes stay.
    }
};
