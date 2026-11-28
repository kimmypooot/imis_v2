<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds Certificates of Employment to the 3.0.0-beta.2 What's New draft.
 * Nothing is added twice.
 */
return new class extends Migration
{
    private const VERSION = '3.0.0-beta.2';

    public function up(): void
    {
        $changelog = DB::table('changelogs')->where('version', self::VERSION)->first();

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
            ['feature', "Certificates of Employment (Human Resources): HRD issues an employee's certificate with their annual gross compensation, filled in from the plantilla and salary schedule, and prints it on the office letterhead with space for the signature and the notary. The head of HRD can sign it with their e-signature, or it can be signed by hand or with PNPKI, and the signed copy goes to the 201 File."],
            ['feature', 'HRD keeps the list of allowances and bonuses on the certificate up to date (Compensation items): fixed monthly or yearly amounts, or a multiple of the monthly salary.'],
        ];
    }
};
