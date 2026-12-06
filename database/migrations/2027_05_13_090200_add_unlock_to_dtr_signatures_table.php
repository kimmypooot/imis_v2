<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * DTR: HRD can unlock a generated sheet so the employee may correct it
     * and generate it again. The unlocked generation is kept (superseded)
     * with who unlocked it, when and why.
     */
    public function up(): void
    {
        Schema::table('dtr_signatures', function (Blueprint $table) {
            $table->foreignId('unlocked_by')->nullable()->after('superseded_at')->constrained('users')->nullOnDelete();
            $table->timestamp('unlocked_at')->nullable()->after('unlocked_by');
            $table->string('unlock_reason')->nullable()->after('unlocked_at');
        });
    }

    public function down(): void
    {
        Schema::table('dtr_signatures', function (Blueprint $table) {
            $table->dropConstrainedForeignId('unlocked_by');
            $table->dropColumn(['unlocked_at', 'unlock_reason']);
        });
    }
};
