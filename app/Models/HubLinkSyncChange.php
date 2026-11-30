<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One value a Hub Links Sync changed in a system's database. `new_value`
 * NULL means the link was cleared because nobody in IMIS matched.
 */
#[Fillable(['hub_link_sync_run_id', 'table_name', 'column_name', 'row_id', 'old_value', 'new_value', 'label'])]
class HubLinkSyncChange extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<HubLinkSyncRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(HubLinkSyncRun::class, 'hub_link_sync_run_id');
    }
}
