<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Recalling an approved leave (an employee called back to work, or the
     * leave cut short): the days from the recall date on are given back to the
     * credits. A leave recalled from its first day is `recalled`; one recalled
     * midway stays approved for the days already taken.
     */
    public function up(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->timestamp('recalled_at')->nullable();
            $table->foreignId('recalled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('recall_from')->nullable();
            $table->text('recall_reason')->nullable();
            $table->decimal('recalled_days', 8, 3)->nullable();
            $table->string('recall_path')->nullable();
            $table->string('recall_name')->nullable();
            $table->string('recall_mime', 100)->nullable();
            $table->unsignedInteger('recall_size')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recalled_by');
            $table->dropColumn(['recalled_at', 'recall_from', 'recall_reason', 'recalled_days', 'recall_path', 'recall_name', 'recall_mime', 'recall_size']);
        });
    }
};
