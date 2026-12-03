<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A pass slip's time as the employee types it is only a reference. What
     * the DTR deducts (a personal pass slip) or credits (official business) is
     * the time the Security Guard on Duty wrote on the signed slip, which HRD
     * record when they verify it.
     */
    public function up(): void
    {
        Schema::table('dtr_slips', function (Blueprint $table) {
            $table->time('actual_time_out')->nullable()->after('time_to');
            $table->time('actual_time_in')->nullable()->after('actual_time_out');
        });
    }

    public function down(): void
    {
        Schema::table('dtr_slips', function (Blueprint $table) {
            $table->dropColumn(['actual_time_out', 'actual_time_in']);
        });
    }
};
