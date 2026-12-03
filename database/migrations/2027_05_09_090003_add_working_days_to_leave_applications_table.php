<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CSC OM No. 26, s. 2026 (IV.1): on the 10-hour compressed workweek a day
     * of vacation or sick leave costs 1.25 days of credits. `days` stays what
     * is charged to the credits, as everything built on it expects;
     * `working_days` is the working days applied for, which is what Section 6.B
     * of the form shows. Earlier applications charged one for one.
     */
    public function up(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->decimal('working_days', 8, 3)->nullable()->after('days');
        });

        DB::table('leave_applications')->update(['working_days' => DB::raw('days')]);
    }

    public function down(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->dropColumn('working_days');
        });
    }
};
