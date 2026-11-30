<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where each connected system keeps its data, so Hub Links Sync can check and
 * fix its links to IMIS people. The database is on IMIS's own MySQL server;
 * a username and password are only set when that system has its own login.
 * The password is encrypted with APP_KEY.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('database_name', 64)->nullable()->after('feed_key');
            $table->string('database_username', 64)->nullable()->after('database_name');
            $table->text('database_password')->nullable()->after('database_username');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['database_name', 'database_username', 'database_password']);
        });
    }
};
