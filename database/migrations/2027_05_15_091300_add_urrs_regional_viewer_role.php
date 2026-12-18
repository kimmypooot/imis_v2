<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * URRS now serves every office, each seeing only its own receipts. The Regional
 * Viewer role reads the reports of all offices and issues or changes nothing.
 * Safe to run twice; does nothing if URRS or the role is not there.
 */
return new class extends Migration
{
    public function up(): void
    {
        $application = DB::table('applications')->where('short_name', 'URRS')->value('id');

        if ($application === null || DB::table('application_roles')->where('application_id', $application)->where('code', 'regional-viewer')->exists()) {
            return;
        }

        DB::table('application_roles')->insert([
            'application_id' => $application,
            'name' => 'URRS Regional Viewer',
            'code' => 'regional-viewer',
            'description' => 'Reads the collection reports of every office; issues and changes nothing',
            'status' => 'active',
            'sort_order' => (int) DB::table('application_roles')->where('application_id', $application)->max('sort_order') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        //
    }
};
