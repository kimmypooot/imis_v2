<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * DTR: HRD's setting for one week (its Monday) of the work arrangement,
 * replacing what the holidays say. `arrangement` is `cww` (10-hour days) or
 * `regular` (8-hour days).
 */
class WorkArrangementWeek extends Model
{
    public const CWW = 'cww';

    public const REGULAR = 'regular';

    protected $fillable = ['week_start', 'arrangement', 'reason'];

    protected function casts(): array
    {
        return ['week_start' => 'date:Y-m-d'];
    }
}
