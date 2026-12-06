<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes the DTR lock after generating, the Tardiness DTR status and the General Payroll print fixes in 3.0.0-beta.3's What's New (the December draft).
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
            ['improvement', 'Generating your DTR now asks for a tick-box certification instead of your password, then asks once more before it is recorded. A generated DTR is locked: you can no longer enter times for it, change who verifies it or generate it again, and any change goes through HRD. If HRD changes it, you generate it again. Print and Export to Excel open only once it is generated.'],
            ['improvement', 'Needs your attention now asks you to generate last month\'s DTR, rather than sign it.'],
            ['improvement', 'The Tardiness page shows whether each employee generated their DTR for the month: generated, changed since generated, or not generated.'],
            ['improvement', 'The DTR remark for a compressed work week day reads "Compressed Work Week", and "CWW" only on the double form where space is tight.'],
            ['improvement', 'The General Payroll prints on folio with a 0.1 in margin and no empty rows below the people, the recap fits one page, columns no longer crowd, designations are short as in the accounting workbook (HRS I, ADA VI), and the signatories under (3) and (4) sit under their text. The payroll page header and buttons are tidied.'],
            ['fix', 'Help texts on the PDS no longer show a stray code in place of an apostrophe, and the boxes in a row of PDS fields line up when a label wraps.'],
        ];
    }
};
