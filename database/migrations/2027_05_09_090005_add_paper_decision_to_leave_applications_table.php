<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Leave on paper: the form is generated with the signatories named and
     * the credits as they stood (both kept here, so a reprint is the same
     * form), wet-signed outside IMIS, and HRD records the decision from the
     * returned copy, with a scan of it.
     */
    public function up(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->json('signatories')->nullable();
            $table->json('certified_credits')->nullable();
            $table->timestamp('certified_at')->nullable();
            $table->string('scan_path')->nullable();
            $table->string('scan_name')->nullable();
            $table->string('scan_mime', 100)->nullable();
            $table->unsignedInteger('scan_size')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leave_applications', function (Blueprint $table) {
            $table->dropColumn(['signatories', 'certified_credits', 'certified_at', 'scan_path', 'scan_name', 'scan_mime', 'scan_size']);
        });
    }
};
