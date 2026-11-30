<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * "This name is that IMIS username": for a person whose name in a connected
 * system differs from IMIS (a married name, a different spelling), so Hub
 * Links Sync can still find them.
 */
#[Fillable(['name', 'username'])]
class HubLinkNameOverride extends Model
{
    /**
     * @return array<string, string> name => username
     */
    public static function asMap(): array
    {
        return static::query()->pluck('username', 'name')->all();
    }
}
