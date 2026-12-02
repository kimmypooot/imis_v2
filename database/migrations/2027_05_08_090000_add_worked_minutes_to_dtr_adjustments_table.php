<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * DTR: an employee on an Office Order can enter the hours they worked
     * for a day (kind `hours`) instead of a time in and out. The hours are
     * kept in minutes; the DTR counts them up to the day's requirement.
     */
    public function up(): void
    {
        Schema::table('dtr_adjustments', function (Blueprint $table) {
            $table->unsignedSmallInteger('worked_minutes')->nullable()->after('time_out');
        });
    }

    public function down(): void
    {
        Schema::table('dtr_adjustments', function (Blueprint $table) {
            $table->dropColumn('worked_minutes');
        });
    }
};
