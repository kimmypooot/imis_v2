<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes deleting a system role in 3.0.0-beta.3's What's New
 * (the December draft). Nothing is added twice, and a published release keeps
 * its notes.
 */
return new class extends Migration
{
    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', '3.0.0-beta.3')->where('status', 'draft')->first();
        $description = 'A Super Administrator can now delete a system role that nobody holds, not only deactivate it.';

        if (! $changelog || DB::table('changelog_items')->where('changelog_id', $changelog->id)->where('description', $description)->exists()) {
            return;
        }

        DB::table('changelog_items')->insert([
            'changelog_id' => $changelog->id,
            'type' => 'improvement',
            'description' => $description,
            'sort_order' => (int) DB::table('changelog_items')->where('changelog_id', $changelog->id)->max('sort_order') + 1,
        ]);
        DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
    }

    public function down(): void
    {
        // A published release keeps its items.
    }
};
