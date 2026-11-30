<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dashboard tips (DashboardTips): the office's changes to a built-in tip
 * (its wording, or switched off; no row = the default), and the tips each
 * person has closed, which never come back for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dashboard_tips', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('title', 80)->nullable();
            $table->string('body', 300)->nullable();
            $table->boolean('enabled')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('dashboard_tip_dismissals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tip_key', 40);
            $table->timestamp('created_at')->nullable();
            $table->unique(['user_id', 'tip_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dashboard_tip_dismissals');
        Schema::dropIfExists('dashboard_tips');
    }
};
