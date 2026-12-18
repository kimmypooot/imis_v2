<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds URRS, the Unified Receipts and Remittance System (../new-urrs,
 * replacing the legacy ../urrs app), to the portal as a hub system owned by
 * the Management Services Division, with the two roles its sign-in accepts.
 *
 * - The launch URL is left empty: set URRS's real address in System
 *   management once it is live (and list its host[:port] in SSO_HUB_HOSTS).
 *   Until then it is listed but nobody can launch it.
 * - No access is granted; assign people from System management. URRS takes
 *   the person's role from the one granted here.
 * - Safe to run twice (it does nothing if URRS is already there).
 *
 * Not reversible: remove the system from System management if it isn't wanted.
 */
return new class extends Migration
{
    /** Role code => [name, description]; the codes are URRS's role values (App\Enums\UserRole). */
    private const ROLES = [
        'administrator' => ['URRS Administrator', 'Everything a collecting officer does, plus maintenance, deposits, backups and legacy import/export'],
        'collecting-officer' => ['URRS Collecting Officer', 'Issues, edits and cancels official receipts and runs the day-to-day collection reports'],
    ];

    public function up(): void
    {
        if (DB::table('applications')->where('short_name', 'URRS')->exists()) {
            return;
        }

        DB::transaction(function () {
            $id = DB::table('applications')->insertGetId([
                'name' => 'Unified Receipts and Remittance System',
                'short_name' => 'URRS',
                'description' => 'Official receipts, collection reports, deposits and remittances',
                'icon' => 'database',
                'url' => null,
                'category' => null,
                'external' => true,
                'featured' => false,
                'status' => 'active',
                'visibility' => 'authenticated',
                'requires_access' => true,
                'sort_order' => (int) DB::table('applications')->max('sort_order') + 1,
                'organizational_unit_id' => DB::table('organizational_units')->where('code', 'MSD')->value('id'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $position = 0;
            foreach (self::ROLES as $code => [$name, $description]) {
                DB::table('application_roles')->insert([
                    'application_id' => $id,
                    'name' => $name,
                    'code' => $code,
                    'description' => $description,
                    'status' => 'active',
                    'sort_order' => $position++,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    public function down(): void
    {
        //
    }
};
