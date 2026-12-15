<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes the December leave calendar, tardiness, PDS and dashboard updates in
 * 3.0.0-beta.3's What's New (the December draft). Nothing is added twice, and
 * a published release keeps its notes.
 */
return new class extends Migration
{
    /** @return array<int, array{0: string, 1: string}> */
    private static function items(): array
    {
        return [
            ['feature', 'The Leave Calendar has an office filter, a name search and an "awaiting decision" filter for those who see every office, and a By office view with one row per person and the number out each day.'],
            ['improvement', 'Before syncing tardiness and undertime to leave credits, a review shows each employee\'s balance now, the days to deduct and the new balance.'],
            ['improvement', 'Your credits on the leave form also list leave with a yearly limit, such as Forced Leave, and what is left of it.'],
            ['improvement', 'A document in your 201 file opens in a window on the page, with a loading screen, instead of a new tab.'],
            ['improvement', 'On your PDS, Add position (and the other Add buttons) sit in the section header, newest-first sections add the new entry on top, and Learning & Development has an Add training button that goes to the L&D log for HRD review.'],
            ['improvement', 'Top management no longer gets notifications that a system\'s figures could not be updated; they stay on the dashboard for those who manage it. The admin dashboard shows who signed in today in place of disk space.'],
            ['fix', 'The leave details window names the Head of Agency, or the officer-in-charge, on leave recorded from the paper form, with HRD shown as who recorded it, and shows the decision date without a time.'],
        ];
    }

    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', '3.0.0-beta.3')->where('status', 'draft')->first();

        if (! $changelog) {
            return;
        }

        foreach (self::items() as [$type, $description]) {
            if (DB::table('changelog_items')->where('changelog_id', $changelog->id)->where('description', $description)->exists()) {
                continue;
            }

            DB::table('changelog_items')->insert([
                'changelog_id' => $changelog->id,
                'type' => $type,
                'description' => $description,
                'sort_order' => (int) DB::table('changelog_items')->where('changelog_id', $changelog->id)->max('sort_order') + 1,
            ]);
        }

        DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
    }

    public function down(): void
    {
        // A published release keeps its items.
    }
};
