<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A database query that was slow, recorded by SlowQueryRecorder for System
 * Health: the SQL without its values, where in the code it ran, the page,
 * job or command that ran it, and how long it took. Kept for 30 days
 * (`model:prune`, daily).
 */
class SlowQuery extends Model
{
    use MassPrunable;

    public const UPDATED_AT = null;

    public const KEEP_DAYS = 30;

    protected $fillable = ['sql_hash', 'sql', 'location', 'source', 'duration_ms'];

    protected function casts(): array
    {
        return [
            'duration_ms' => 'integer',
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
