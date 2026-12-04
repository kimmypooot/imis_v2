<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Whether the employee is a person with disability, and their PWD ID
     * number (encrypted with APP_KEY, like the other ID numbers).
     */
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->boolean('is_pwd')->default(false)->after('biometric_id');
            $table->text('pwd_id_number')->nullable()->after('is_pwd');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['is_pwd', 'pwd_id_number']);
        });
    }
};
