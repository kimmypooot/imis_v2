<?php

use App\Support\PermissionCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds `hub_links.sync` (Hub Links Sync: reading and fixing connected
 * systems' databases). No role gets it; Super Administrators pass every
 * check anyway.
 */
return new class extends Migration
{
    private const PERMISSION = 'hub_links.sync';

    public function up(): void
    {
        if (! DB::table('permissions')->where('name', self::PERMISSION)->exists()) {
            DB::table('permissions')->insert([
                'name' => self::PERMISSION,
                'display_name' => 'Hub Links Sync',
                'description' => 'Check and fix connected systems\' links to IMIS accounts in their databases.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        PermissionCache::flush();
    }

    public function down(): void
    {
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id');

        if ($permissionId !== null) {
            DB::table('permission_role')->where('permission_id', $permissionId)->delete();
            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        PermissionCache::flush();
    }
};
