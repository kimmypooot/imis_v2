<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes Compensatory Time Off, the Family Visit list and the office holidays in
 * the calendars in 3.0.0-beta.3's What's New (the December draft). Nothing is
 * added twice, and a published release keeps its notes.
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
            ['feature', 'Compensatory Time Off: HR enter the hours and expiry from each signed certificate (many people at once on CTO Credits), the credits go on the leave card at 8 hours a day, employees file them as leave, and what is unused lapses on the certificate\'s valid-until date. A day of it costs the hours of that day\'s work calendar (10 or 8).'],
            ['improvement', 'Employees see how much compensatory time off they have left and when the soonest of it expires, on My Leave.'],
            ['improvement', 'A new Family Visit page lists everyone with a switch for who is eligible.'],
            ['improvement', 'Holidays limited to certain offices now apply in the Calendar of Activities and the leave calendars too, and a local holiday no longer changes the regional work arrangement.'],
            ['fix', 'The monthly leave card shows leave approved in IMIS for months not yet on the paper card, instead of leaving them blank.'],
            ['fix', 'Long values on My Employee Record and My Service Record shrink to fit instead of being cut off.'],
        ];
    }
};
