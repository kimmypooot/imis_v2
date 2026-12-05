<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes the leave rules brought in line with the CSC's Leave Administration Course (LACE) in 3.0.0-beta.3's What's New (the December draft).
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
            ['improvement', 'Terminal leave is now computed the CSC way: the highest monthly salary received in government service (here and on the service record) × the days × 0.0481927, instead of the current salary ÷ 22.'],
            ['improvement', 'Leave monetization follows the Omnibus Rules: at least 15 days of Vacation Leave, 5 kept, up to 30 days a year (HR can change the three numbers in HR Settings). Monetizing 50% or more of VL and SL for a health, financial aid, education or loan need is a separate request with a reason, and Sick Leave only once VL is used up.'],
            ['improvement', 'HRD sees possible habitual undertime (10 times a month for two months) and an AWOL watch (5 or more working days absent in a row, and the 30-day mark for dropping from the rolls) on the Tardiness & Undertime page.'],
            ['improvement', 'Leave without pay is refused while you still have leave credits (unless you attach the secondment order) and is limited to one year. The loyalty award shows leave without pay against its allowance (50 days in 10 years, 25 in 5).'],
            ['feature', 'New leave types: Maternity Leave for a miscarriage (60 days), Maternity Leave allocated to the child\'s father (7 days) and Adoption Leave for the spouse of a female adopter (7 days). Paternity Leave must end within 60 days after delivery, the Rehabilitation Privilege is at most 6 months and earns no Vacation or Sick Leave, and someone on detail has their leave recommended by the head of the office they are detailed to.'],
            ['improvement', 'The forced leave report counts Vacation Leave a person monetized this year, so someone with 15 days who monetized 10 is still listed.'],

        ];
    }
};
