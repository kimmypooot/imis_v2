<?php

use App\Support\PermissionCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Adds `leave.card_edit`, granted to no role: admins give it to the HRD
 * chief's and the leave focal person's roles (Roles & Permissions).
 */
return new class extends Migration
{
    private const PERMISSION = 'leave.card_edit';

    public function up(): void
    {
        $permissionId = DB::table('permissions')->where('name', self::PERMISSION)->value('id')
            ?? DB::table('permissions')->insertGetId([
                'name' => self::PERMISSION,
                'display_name' => 'Leave Card Edit',
                'description' => 'Permission to '.self::PERMISSION.'.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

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
