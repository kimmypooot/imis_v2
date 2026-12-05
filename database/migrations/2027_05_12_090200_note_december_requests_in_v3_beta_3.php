<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes the December requests (holidays by office, Family Visit Privilege, leave sync preview and more) in 3.0.0-beta.3's What's New.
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
            ['feature', 'Holidays can be limited to certain offices (a local holiday), and the Regional Office covers all its divisions and units in one choice. Leave days and the DTR follow each person\'s office.'],
            ['feature', 'Family Visit Privilege (two working days a month, not carried over) for officials of Director II and above; HR marks who is eligible in the leave settings, and the profile shows it.'],
            ['improvement', 'The SALN list leaves out staff with inactive accounts.'],
            ['improvement', 'Leave card sync shows profile photos and lets you open each card\'s imported months before syncing.'],
            ['improvement', 'One Cancel button on a leave application (it withdraws before a decision and asks HRD once approved); HRD can Recall an approved leave from its page.'],
            ['improvement', 'Email notifications are off for everyone by default, the weekly summary too; people turn them on in their notification settings.'],
            ['fix', 'The header of the printed leave form is centered on the page.'],
        ];
    }
};
