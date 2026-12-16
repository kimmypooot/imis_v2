<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Leyte I and Leyte II are now called by where they are: Tacloban and Palo.
 * Codes (LFO-I, LFO-II) don't change, so connected systems are not affected.
 * A name or label an admin has edited is kept. Noted in 3.0.0-beta.3's
 * What's New while it is still a draft.
 */
return new class extends Migration
{
    /** @var array<string, array<string, array{0: string, 1: string}>> code => column => [old, new] */
    private const RENAMES = [
        'LFO-I' => [
            'name' => ['CSC Field Office - Leyte I', 'CSC Field Office - Leyte (Tacloban)'],
            'short_name' => ['FO-Leyte I', 'FO-Leyte (Tacloban)'],
        ],
        'LFO-II' => [
            'name' => ['CSC Field Office - Leyte II', 'CSC Field Office - Leyte (Palo)'],
            'short_name' => ['FO-Leyte II', 'FO-Leyte (Palo)'],
        ],
    ];

    private const NOTE = 'Offices: CSC Field Office - Leyte I is now CSC Field Office - Leyte (Tacloban), and Leyte II is now Leyte (Palo). Office codes are unchanged.';

    public function up(): void
    {
        $this->rename(0, 1);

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

        DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
    }

    public function down(): void
    {
        $this->rename(1, 0);
    }

    private function rename(int $from, int $to): void
    {
        foreach (self::RENAMES as $code => $columns) {
            foreach ($columns as $column => $names) {
                DB::table('organizational_units')
                    ->where('code', $code)
                    ->where($column, $names[$from])
                    ->update([$column => $names[$to], 'updated_at' => now()]);
            }
        }
    }
};
