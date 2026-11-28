<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The revamped "Needs your attention" card in the 3.0.0-beta.2 What's New draft. Only a
 * draft is touched: a published release keeps its notes. Nothing is added
 * twice.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.2';

    // At most 500 characters (changelog_items.description).
    private const ENTRY = 'The "Needs your attention" card on the home page now covers every queue you handle: DTR days to verify, PDS submissions, L&D entries, data-correction requests, SALNs and payrolls to finalize, besides leave, payslips and payroll tax. It splits what you do for others from your own items, says how long each has waited, puts urgent ones first (a leave starting today or tomorrow, or anything waiting 3 days or more) and refreshes when a new notification arrives.';

    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', self::VERSION)->where('status', 'draft')->first();

        if (! $changelog) {
            return;
        }

        DB::transaction(function () use ($changelog) {
            $items = DB::table('changelog_items')->where('changelog_id', $changelog->id);

            if ((clone $items)->where('description', self::ENTRY)->exists()) {
                return;
            }

            DB::table('changelog_items')->insert([
                'changelog_id' => $changelog->id,
                'type' => 'improvement',
                'description' => self::ENTRY,
                'sort_order' => (int) (clone $items)->max('sort_order') + 1,
            ]);

            DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // A published release keeps its items; the draft can still be edited under Admin → Changelog.
    }
};
