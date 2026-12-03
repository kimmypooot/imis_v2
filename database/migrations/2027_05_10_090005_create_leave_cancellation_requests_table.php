<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An employee asks to cancel an approved leave, from a date, with the
     * reason. HRD approve (the days from then on are taken off the leave and
     * their credits given back) or reject it.
     */
    public function up(): void
    {
        Schema::create('leave_cancellation_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('leave_application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('effective_date');
            $table->text('reason');
            $table->string('status', 12)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_remarks')->nullable();
            $table->timestamps();

            $table->index(['leave_application_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_cancellation_requests');
    }
};
