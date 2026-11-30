<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The office's change to one built-in dashboard tip (DashboardTips): new
 * wording, or switched off. Deleting the row puts the default back.
 */
#[Fillable(['key', 'title', 'body', 'enabled', 'updated_by'])]
class DashboardTip extends Model
{
    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
