<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A month HRD typed on the card in IMIS (not from the workbook). It is
     * for display only and must not make the person "card managed".
     */
    public function up(): void
    {
        Schema::table('leave_card_months', function (Blueprint $table) {
            $table->boolean('entered_in_imis')->default(false)->after('applications');
        });
    }

    public function down(): void
    {
        Schema::table('leave_card_months', function (Blueprint $table) {
            $table->dropColumn('entered_in_imis');
        });
    }
};
