<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hub Links Sync also pairs each person's role in a system with their IMIS
 * System Access grant; a run counts the grants it set.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hub_link_sync_runs', function (Blueprint $table) {
            $table->unsignedInteger('roles_changed')->default(0)->after('cleared');
        });
    }

    public function down(): void
    {
        Schema::table('hub_link_sync_runs', function (Blueprint $table) {
            $table->dropColumn('roles_changed');
        });
    }
};
