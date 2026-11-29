<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A page that was slow to answer, recorded by RecordSlowRequests for
 * System Health: the method and route pattern, how long it took and how
 * many database queries it ran. Kept for 30 days (`model:prune`, daily).
 */
class SlowRequest extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const KEEP_DAYS = 30;

    protected $fillable = ['method', 'route', 'duration_ms', 'queries'];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
            'queries' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
