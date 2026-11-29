<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pages that were slow to answer (System Health → Slow pages): the route
 * pattern only — no user, no IDs, no query string — so nothing personal
 * is kept. Pruned after 30 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slow_requests', function (Blueprint $table) {
            $table->id();
            $table->string('method', 10);
            $table->string('route');
            $table->unsignedInteger('duration_ms');
            $table->unsignedInteger('queries');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slow_requests');
    }
};
