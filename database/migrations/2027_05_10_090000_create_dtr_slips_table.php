<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * DTR: Official Business Authorization Slips (OBAS) and DTR Adjustment /
     * Pass Slips (DTRA/PS), as ROO No. 299, s. 2026 requires them. Filed in
     * IMIS, printed, signed by hand and attached to the DTR when it goes to
     * HRD, who verify them there. Official business is time rendered: it is
     * not undertime and is not charged to leave credits.
     */
    public function up(): void
    {
        Schema::create('dtr_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 12);
            $table->string('control_number', 30)->nullable()->unique();
            $table->string('verify_code', 40)->unique();
            $table->date('date_from');
            $table->date('date_to');
            $table->time('time_from');
            $table->time('time_to');
            $table->text('purpose');
            $table->string('destination')->nullable();
            // A pass slip is for official business or personal; an OBAS is always official.
            $table->boolean('is_official')->default(true);
            // The approver named on the form when it was generated.
            $table->json('approver')->nullable();
            $table->string('status', 12)->default('filed');
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'date_from', 'date_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dtr_slips');
    }
};
