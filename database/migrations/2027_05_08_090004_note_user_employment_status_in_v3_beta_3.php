<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes the employment status when adding users in 3.0.0-beta.3's What's New (the December draft).
 * Nothing is added twice, and a published release keeps its notes.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.3';

    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', self::VERSION)->where('status', 'draft')->first();

        if (! $changelog) {
            return;
        }

        DB::transaction(function () use ($changelog) {
            $existing = DB::table('changelog_items')->where('changelog_id', $changelog->id)->pluck('description')->all();
            $next = (int) DB::table('changelog_items')->where('changelog_id', $changelog->id)->max('sort_order') + 1;

            foreach (self::items() as [$type, $description]) {
                if (in_array($description, $existing, true)) {
                    continue;
                }

                DB::table('changelog_items')->insert([
                    'changelog_id' => $changelog->id,
                    'type' => $type,
                    'description' => $description,
                    'sort_order' => $next++,
                ]);
            }

            DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
        });
    }

    public function down(): void
    {
        // A published release keeps its items.
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private static function items(): array
    {
        return [
            ['improvement', 'Adding a user now asks for the employment status. Casual, contractual, Job Order and Contract of Service staff give a designation, such as Driver, instead of picking a plantilla item, and the bulk user import has an employment status column too.'],
        ];
    }
};
