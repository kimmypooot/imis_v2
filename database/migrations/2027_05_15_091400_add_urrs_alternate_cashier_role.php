<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A colleague designated to issue receipts while the collecting officer is away.
 * Same access as a Collecting Officer, but never named as the collecting officer on a receipt.
 * Safe to run twice; does nothing if URRS or the role is not there.
 */
return new class extends Migration
{
    public function up(): void
    {
        $application = DB::table('applications')->where('short_name', 'URRS')->value('id');

        if ($application === null || DB::table('application_roles')->where('application_id', $application)->where('code', 'alternate-cashier')->exists()) {
            return;
        }

        DB::table('application_roles')->insert([
            'application_id' => $application,
            'name' => 'URRS Alternate Cashier',
            'code' => 'alternate-cashier',
            'description' => 'Issues receipts for the office while the collecting officer is away; is not named as collecting officer',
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
