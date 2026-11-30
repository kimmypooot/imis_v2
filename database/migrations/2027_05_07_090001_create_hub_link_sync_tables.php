<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hub Links Sync records: each sync run, every value it changed (old and new,
 * so a run can be undone by hand), and the "this name is that username"
 * overrides for people whose name differs between a system and IMIS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hub_link_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('changed')->default(0);
            $table->unsignedInteger('cleared')->default(0);
            $table->unsignedInteger('blocked')->default(0);
            $table->string('outcome', 20);
            $table->timestamps();
        });

        Schema::create('hub_link_sync_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hub_link_sync_run_id')->constrained()->cascadeOnDelete();
            $table->string('table_name');
            $table->string('column_name');
            $table->unsignedBigInteger('row_id');
            $table->unsignedBigInteger('old_value')->nullable();
            $table->unsignedBigInteger('new_value')->nullable();
            $table->string('label')->nullable();
        });

        Schema::create('hub_link_name_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('username');
            $table->timestamps();
        });

        DB::table('hub_link_name_overrides')->insert([
            // HUMANS action officer whose name is spelled differently in IMIS.
            ['name' => 'Don Mark D. Delos Reyes', 'username' => 'dddelosreyes', 'created_at' => now(), 'updated_at' => now()],
            // BMIS employee listed under her full married name.
            ['name' => 'Ma. Desiree D. Duzon-Lampaya', 'username' => 'mtduzon', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_link_name_overrides');
        Schema::dropIfExists('hub_link_sync_changes');
        Schema::dropIfExists('hub_link_sync_runs');
    }
};
