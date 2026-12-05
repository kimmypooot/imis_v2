<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A holiday can apply to only some offices (a local holiday such as a city
 * charter day). `offices` holds "regional" (the Regional Office, with all
 * its divisions and units) and/or the ids of field and satellite offices;
 * empty means every office.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->json('offices')->nullable()->after('proclamation');
        });
    }

    public function down(): void
    {
        Schema::table('holidays', function (Blueprint $table) {
            $table->dropColumn('offices');
        });
    }
};
