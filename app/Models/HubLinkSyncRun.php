<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One Hub Links Sync of a system: who ran it (none from the console), how
 * many links it changed or cleared, and how many columns it had to leave.
 */
#[Fillable(['application_id', 'user_id', 'changed', 'cleared', 'roles_changed', 'blocked', 'outcome'])]
class HubLinkSyncRun extends Model
{
    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<HubLinkSyncChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(HubLinkSyncChange::class);
    }
}
