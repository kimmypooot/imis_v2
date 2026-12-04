<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An upload is for one chosen month: HRD picks it before uploading, only that
 * month's punches are stored, and the rest of the file is counted as outside
 * the month.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('biometric_imports', function (Blueprint $table) {
            $table->string('import_month', 7)->nullable()->after('file_hash');
            $table->unsignedInteger('rows_outside_month')->default(0)->after('rows_before_start');
        });
    }

    public function down(): void
    {
        Schema::table('biometric_imports', function (Blueprint $table) {
            $table->dropColumn(['import_month', 'rows_outside_month']);
        });
    }
};
