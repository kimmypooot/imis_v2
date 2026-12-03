<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CSC OM No. 26, s. 2026 (II): a week whose Friday is a holiday or work
     * suspension is worked as 8-hour days from Monday to Thursday instead of
     * the 10-hour compressed workweek. The week is worked out from the holidays
     * unless HRD sets it here (a Central Office calendar, a suspension).
     * `work_schedules.fallback_schedule_id` is the schedule an employee on that
     * schedule follows in such a week. The stock Compressed Work Week gets the
     * Regular Flexible Working Hours schedule.
     */
    public function up(): void
    {
        Schema::create('work_arrangement_weeks', function (Blueprint $table) {
            $table->id();
            $table->date('week_start')->unique();
            $table->string('arrangement', 10);
            $table->string('reason', 160)->nullable();
            $table->timestamps();
        });

        Schema::table('work_schedules', function (Blueprint $table) {
            $table->foreignId('fallback_schedule_id')->nullable()->after('rest_weekdays')->constrained('work_schedules')->nullOnDelete();
        });

        $flexible = DB::table('work_schedules')->where('name', 'Regular Flexible Working Hours (7:00 to 9:00 arrival, 8 hours, noon break)')->value('id');

        if ($flexible !== null) {
            DB::table('work_schedules')->where('name', 'like', 'Compressed Work Week%')->update(['fallback_schedule_id' => $flexible, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::table('work_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fallback_schedule_id');
        });
        Schema::dropIfExists('work_arrangement_weeks');
    }
};
