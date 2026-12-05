<?php

use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Family Visit Privilege (CESB Resolution No. 815, s. 2010: two working
 * days a month, not cumulative) for Director II and above. HR marks who is
 * eligible on the employee's leave settings; Directors II to IV and the
 * Regional Director positions are marked here to begin with.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('family_visit_eligible')->default(false);
        });

        Schema::table('leave_types', function (Blueprint $table) {
            $table->boolean('requires_family_visit')->default(false);
            $table->decimal('max_days_per_month', 5, 2)->nullable();
        });

        if (DB::table('leave_types')->exists()) {
            (new LeaveTypeSeeder)->run();
        }

        $eligible = DB::table('users')->where(fn ($query) => $query
            ->where('position', 'like', 'Director II%')->orWhere('position', 'like', 'Director III%')->orWhere('position', 'like', 'Director IV%')
            ->orWhere('position', 'like', 'Regional Director%')->orWhere('position', 'like', 'Assistant Regional Director%'))
            ->pluck('id');

        DB::table('employees')->whereIn('user_id', $eligible)->update(['family_visit_eligible' => true]);
    }

    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn(['requires_family_visit', 'max_days_per_month']);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('family_visit_eligible');
        });
    }
};
