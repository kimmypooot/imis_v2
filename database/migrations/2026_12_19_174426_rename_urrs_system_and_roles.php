<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * URRS's name was clarified as the Unified Receipts and Reporting System
 * (it reports collections; it never remits funds itself), and its role
 * names no longer repeat "URRS" now that the application already groups
 * them. Role codes (App\Enums\UserRole) are unchanged.
 */
return new class extends Migration
{
    private const ROLE_NAMES = [
        'administrator' => 'Administrator',
        'collecting-officer' => 'Collecting Officer',
        'regional-viewer' => 'Regional Viewer',
        'alternate-cashier' => 'Alternate Cashier',
    ];

    public function up(): void
    {
        $applicationId = DB::table('applications')->where('short_name', 'URRS')->value('id');

        if ($applicationId === null) {
            return;
        }

        DB::table('applications')->where('id', $applicationId)->update([
            'name' => 'Unified Receipts and Reporting System',
            'updated_at' => now(),
        ]);

        foreach (self::ROLE_NAMES as $code => $name) {
            DB::table('application_roles')
                ->where('application_id', $applicationId)
                ->where('code', $code)
                ->update(['name' => $name, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        //
    }
};
