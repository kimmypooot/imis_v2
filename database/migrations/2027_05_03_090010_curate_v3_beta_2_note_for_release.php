<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The last edit of the 3.0.0-beta.2 What's New draft before it is published
 * on 30 November: entries added since the last curation were appended after
 * the fixes, so every entry goes back to its group (new, improved, fixed) in
 * the order it already had there; the two announcement-formatting entries
 * become one; and the tighter spacing between cards gets a line right after
 * the calmer look. Only a draft is touched: a published release keeps its notes.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.2';

    private const ANNOUNCEMENT_FORMATTING = 'Announcements can now have headings, bold and italic text, links with their own labels, quotations, dividers and colored boxes for notes, reminders, important points and deadlines. The editor has a formatting toolbar and a Preview tab that shows the announcement as staff will see it.';

    private const ANNOUNCEMENT_SECTIONS = 'A long announcement lists its sections under "On this page", and each announcement has a button to copy its link.';

    private const CARD_SPACING = 'Cards and tiles sit closer together, the same on every page, so more fits on the screen without crowding.';

    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', self::VERSION)->where('status', 'draft')->first();

        if (! $changelog) {
            return;
        }

        DB::transaction(function () use ($changelog) {
            $items = DB::table('changelog_items')->where('changelog_id', $changelog->id);

            // One entry for announcement formatting.
            if ((clone $items)->where('description', self::ANNOUNCEMENT_SECTIONS)->exists()) {
                (clone $items)->where('description', self::ANNOUNCEMENT_FORMATTING)->update([
                    'description' => 'Announcements can now have headings, bold and italic text, links with their own labels, quotations, dividers and colored boxes for notes, reminders, important points and deadlines; a long one lists its sections under "On this page", and each has a button to copy its link. The editor has a formatting toolbar and a Preview tab that shows the announcement as staff will see it.',
                ]);
                (clone $items)->where('description', self::ANNOUNCEMENT_SECTIONS)->delete();
            }

            // The spacing between cards, right after the entry about the calmer look
            // (that entry is near the column's 500 characters, so it gets its own).
            $look = (clone $items)->where('description', 'like', 'A clearer, calmer look:%')->first();
            if ($look && ! (clone $items)->where('description', self::CARD_SPACING)->exists()) {
                DB::table('changelog_items')->insert([
                    'changelog_id' => $changelog->id,
                    'type' => 'improvement',
                    'description' => self::CARD_SPACING,
                    'sort_order' => $look->sort_order,
                ]);
            }

            // Back into their groups, keeping each group's order.
            $groups = ['feature' => 0, 'improvement' => 1, 'fix' => 2];
            (clone $items)->orderBy('sort_order')->orderBy('id')->get(['id', 'type'])
                ->sortBy(fn (object $item) => $groups[$item->type] ?? 3)
                ->values()
                ->each(fn (object $item, int $order) => DB::table('changelog_items')->where('id', $item->id)->update(['sort_order' => $order]));

            DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // The earlier order is not restored; the draft can still be edited under Admin → Changelog.
    }
};
