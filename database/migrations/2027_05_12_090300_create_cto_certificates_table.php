<?php

use Database\Seeders\LeaveTypeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compensatory Time Off: HRD keeps the signed Certificate of Compensatory
 * Overtime Credits on paper and enters its hours and validity here. The
 * hours are credited to the leave card as days (8 hours = 1 day) and the
 * unused part lapses when the certificate expires.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cto_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('minutes');
            $table->date('issued_on');
            $table->date('valid_until');
            $table->string('remarks', 500)->nullable();
            $table->foreignId('ledger_entry_id')->nullable()->constrained('leave_ledger_entries')->nullOnDelete();
            $table->date('lapsed_at')->nullable();
            $table->decimal('lapsed_days', 8, 3)->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'valid_until']);
        });

        if (DB::table('leave_types')->exists()) {
            (new LeaveTypeSeeder)->run();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cto_certificates');
    }
};
