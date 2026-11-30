<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Database queries that were slow (System Health → Slow queries): the SQL
 * with its values taken out, where in the code it ran, and the page, job
 * or command that ran it. No user and no values, so nothing personal is
 * kept. Pruned after 30 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slow_queries', function (Blueprint $table) {
            $table->id();
            $table->char('sql_hash', 40)->index();
            $table->text('sql');
            $table->string('location')->nullable();
            $table->string('source');
            $table->unsignedInteger('duration_ms');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('slow_queries');
    }
};
