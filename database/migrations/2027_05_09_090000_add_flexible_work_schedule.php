<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds the Regular Flexible Working Hours schedule of CSC OM No. 26, s. 2026
 * (V.1 and V.2): report anytime from 7:00 to 9:00, render 8 working hours
 * besides the one-hour lunch break, within 7:00 to 6:00. Arriving after 9:00
 * is late, and staying past 6:00 doesn't make it up. The old fixed 8:00 to
 * 5:00 schedule is left as it is. Nothing is added twice.
 */
return new class extends Migration
{
    private const NAME = 'Regular Flexible Working Hours (7:00 to 9:00 arrival, 8 hours, noon break)';

    public function up(): void
    {
        if (DB::table('work_schedules')->where('name', self::NAME)->exists()) {
            return;
        }

        DB::table('work_schedules')->insert([
            'name' => self::NAME,
            'start_time' => '07:00:00',
            'latest_arrival' => '09:00:00',
            'required_minutes' => 480,
            'break_start' => '12:00:00',
            'break_minutes' => 60,
            'rest_weekdays' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        $id = DB::table('work_schedules')->where('name', self::NAME)->value('id');

        if ($id !== null && ! DB::table('employee_work_schedules')->where('work_schedule_id', $id)->exists()) {
            DB::table('work_schedules')->where('id', $id)->delete();
        }
    }
};
