<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The admin dashboard's "Needs attention" in the 3.0.0-beta.2 What's New draft. Only a
 * draft is touched: a published release keeps its notes. Nothing is added
 * twice.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.2';

    // At most 500 characters (changelog_items.description).
    private const ENTRY = 'The admin dashboard now opens with "Needs attention": health check problems (backups, scheduled tasks, failed jobs, mail), API tokens that have expired or will within 14 days, sign-in lockouts, accounts due for deactivation, new feedback and systems left in maintenance, each with a link to the page that settles it. The Login Activity tile also counts failed sign-ins today, and the roles, offices and top-systems charts that repeated other pages are gone.';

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
