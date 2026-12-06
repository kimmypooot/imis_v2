<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes the plain-language Executive Dashboard in 3.0.0-beta.3's What's New (the December draft).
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
            ['feature', 'The Executive Dashboard has new figures top management asked for: the longest wait for a leave decision, an Attendance section (staff who were late and days absent, from the DTR for the last finished month, counting only employees whose biometric log was uploaded), and how far this month\'s payroll has come.'],
            ['improvement', 'The Executive Dashboard now speaks plainly. Status words are "Out of date", "Could not update" and "Not responding", the systems board shows only systems that share figures, and failure reasons stay with the people who run IMIS.'],
            ['improvement', 'IMIS health and portal usage moved to their own "IMIS health and usage" tab on the Executive Dashboard, seen only by those who manage it. Top management no longer sees them, or gets their alerts.'],
        ];
    }
};
