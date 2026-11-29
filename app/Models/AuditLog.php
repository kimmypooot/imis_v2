<?php

namespace App\Models;

use App\Enums\AuditEvent;
use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One append-only audit record. Written only by App\Support\Audit\AuditLogger
 * (which sets every column itself — nothing here is fillable, so no
 * request payload can ever be mass-assigned into a log row, including
 * `actor_id`). Once saved, an entry can be neither updated nor deleted
 * through Eloquent; there are also no routes that try to.
 *
 * @property array<string, mixed>|null $metadata
 * @property-read int $attempts on the failed sign-ins grouped by IP (ActivityLogController)
 * @property-read string|null $last_seen on the same grouped query
 */
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => AuditEvent::class,
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
