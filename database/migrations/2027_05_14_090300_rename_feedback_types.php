<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Feedback types became Problem, Suggestion and Comment. Also notes this in
 * 3.0.0-beta.3's What's New (the December draft).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('feedback')->where('type', 'feedback')->update(['type' => 'comment']);
        DB::table('feedback')->where('type', 'recommendation')->update(['type' => 'suggestion']);

        $changelog = DB::table('changelogs')->where('version', '3.0.0-beta.3')->where('status', 'draft')->first();
        $description = 'Send feedback now has a Problem type (with Suggestion and Comment), you can answer replies under My Feedback, and you are told when yours is resolved.';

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
        // The old types cannot be told apart again.
    }
};
