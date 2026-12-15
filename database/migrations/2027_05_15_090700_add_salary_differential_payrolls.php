<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A salary differential (what a retroactive promotion or step increase adds
 * to months already paid) is a separate payroll that goes through Accounting
 * like the monthly one. A run now has a kind and a sequence, so a month can
 * hold its regular payroll and any number of differential ones, and an entry
 * keeps the month-by-month computation it was made from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('kind', 20)->default('regular')->after('month'); // regular | differential
            $table->unsignedTinyInteger('sequence')->default(1)->after('kind');
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropUnique(['year', 'month']);
            $table->unique(['year', 'month', 'kind', 'sequence']);
        });

        Schema::table('payroll_entries', function (Blueprint $table) {
            $table->json('differential')->nullable()->after('cancel_reason');
        });
    }

    public function down(): void
    {
        Schema::table('payroll_entries', function (Blueprint $table) {
            $table->dropColumn('differential');
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropUnique(['year', 'month', 'kind', 'sequence']);
            $table->unique(['year', 'month']);
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn(['kind', 'sequence']);
        });
    }
};
