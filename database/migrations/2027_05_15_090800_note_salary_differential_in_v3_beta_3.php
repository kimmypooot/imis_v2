<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notes the Work Calendar for employees, the payroll review before submitting
 * and salary differential payrolls in 3.0.0-beta.3's What's New. Nothing is
 * added twice, and a published release keeps its notes.
 */
return new class extends Migration
{
    /** @return array<int, array{0: string, 1: string}> */
    private static function items(): array
    {
        return [
            ['feature', 'Salary differential (Admin → HR → Payroll): for a promotion or step increase that took effect before it was paid, HRD pick the employees and months and IMIS works out the basic salary still due, with the GSIS and PhilHealth that follow it (not PERA), as a payroll of its own that goes to Accounting for withholding tax.'],
            ['improvement', 'The Work Calendar is open to every employee to view, so staff can see which weeks are 10-hour compressed workweek and which are 8-hour days. Only HRD can change it.'],
            ['improvement', 'Submitting a payroll to Accounting first shows a review of every employee\'s basic, gross, deductions (with a breakdown on toggle), amount with tax and total.'],
        ];
    }

    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', '3.0.0-beta.3')->where('status', 'draft')->first();

        if (! $changelog) {
            return;
        }

        foreach (self::items() as [$type, $description]) {
            if (DB::table('changelog_items')->where('changelog_id', $changelog->id)->where('description', $description)->exists()) {
                continue;
            }

            DB::table('changelog_items')->insert([
                'changelog_id' => $changelog->id,
                'type' => $type,
                'description' => $description,
                'sort_order' => (int) DB::table('changelog_items')->where('changelog_id', $changelog->id)->max('sort_order') + 1,
            ]);
        }

        DB::table('changelogs')->where('id', $changelog->id)->update(['updated_at' => now()]);
    }

    public function down(): void
    {
        // A published release keeps its items.
    }
};
