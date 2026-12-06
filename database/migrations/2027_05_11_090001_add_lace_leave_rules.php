<?php

use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Leave rules the CSC's Leave Administration Course for Effectiveness (LACE,
 * April 2026) spells out: Paternity Leave ends within 60 days after delivery;
 * Adoption Leave has a 7-day case for the spouse of a female adopter;
 * Maternity Leave has a 60-day case for a miscarriage and a 7-day allocation to
 * the child's father; the Rehabilitation Privilege is at most 6 months; the
 * Special Leave Benefits for Women say what a surgery's recuperation may take.
 * New leave types are added by the seeder (an existing type is never changed
 * there), and the rules for existing ones are filled in only where HR had not
 * set them.
 */
return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits a column change at once, so a run that failed later on
        // left it behind; running again must not add it twice.
        if (! Schema::hasColumn('leave_types', 'event_allows_before')) {
            Schema::table('leave_types', function (Blueprint $table) {
                // A leave tied to an event (a birth) that may start before it, but must end within the window after it.
                $table->boolean('event_allows_before')->default(false)->after('event_window_days');
            });
        }

        // Only where leave types already exist: a new install gets them all from the seeder.
        if (DB::table('leave_types')->exists()) {
            (new LeaveTypeSeeder)->run();
        }

        DB::table('leave_types')->where('code', 'PL')->whereNull('event_label')->update([
            'event_label' => 'Date of delivery (the expected date, if the child is not born yet)',
            'event_window_days' => 60,
            'event_allows_before' => true,
        ]);

        DB::table('leave_types')->where('code', 'RL')->whereNull('max_days_per_filing')->update([
            'max_days_per_filing' => LeaveTypeSeeder::REHABILITATION_DAYS,
            'counts_calendar_days' => true,
        ]);
        DB::table('leave_types')->where('code', 'RL')->whereNull('description')->update([
            'description' => 'For wounds or injuries suffered in the performance of duty, up to 6 months with full salary and benefits. No Vacation or Sick Leave is earned while on it.',
        ]);

        DB::table('leave_types')->where('code', 'SLBW')->whereNull('description')->update([
            'description' => 'Up to 2 months a year for a surgery on a gynecological disorder: a minor one needs up to 2 weeks of recuperation, a major one 3 weeks to 2 months. Beyond 2 months use Sick Leave, then Vacation Leave. Earned credits may cover the days before and in confinement.',
        ]);
    }

    public function down(): void
    {
        Schema::table('leave_types', function (Blueprint $table) {
            $table->dropColumn('event_allows_before');
        });
    }
};
