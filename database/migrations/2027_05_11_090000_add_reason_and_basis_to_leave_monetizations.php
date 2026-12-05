<?php

use App\Support\Settings\SettingRegistry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Monetization follows the Omnibus Rules on Leave as the CSC teaches them
 * (LACE, April 2026): a regular request needs 15 days of Vacation Leave, keeps
 * 5 and totals at most 30 days a year; 50% or more of VL and SL is allowed
 * for a valid reason (health, financial aid, education, loans…). Terminal
 * leave is the highest monthly salary × days × 0.0481927. Each request keeps
 * which route and which salary basis it used, so a later change of the rules
 * never rewrites an earlier one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_monetizations', function (Blueprint $table) {
            // 'regular' or 'special' (50% or more, with a reason); terminal leave is always 'regular'.
            $table->string('mode', 10)->default('regular')->after('kind');
            $table->string('reason_category', 30)->nullable()->after('mode');
            // 'current' salary ÷ 22 per day, or the 'highest' salary received × the terminal leave factor.
            $table->string('salary_basis', 10)->default('current')->after('monthly_salary');
            $table->decimal('factor', 9, 7)->nullable()->after('salary_basis');
        });

        SettingRegistry::sync();
    }

    public function down(): void
    {
        Schema::table('leave_monetizations', function (Blueprint $table) {
            $table->dropColumn(['mode', 'reason_category', 'salary_basis', 'factor']);
        });
    }
};
