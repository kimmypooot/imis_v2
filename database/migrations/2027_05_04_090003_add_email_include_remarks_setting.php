<?php

use App\Support\Settings\SettingRegistry;
use Illuminate\Database\Migrations\Migration;

/**
 * System Settings → Notifications → "Include remarks in emails" (off): a
 * notification sent by email leaves out remarks, reasons and notes and
 * points to IMIS instead (NotificationTemplates::emailMessage).
 */
return new class extends Migration
{
    public function up(): void
    {
        SettingRegistry::sync();
    }

    public function down(): void
    {
        // The setting row is harmless to keep; SettingRegistry owns its definition.
    }
};
