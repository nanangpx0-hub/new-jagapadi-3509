<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Riwayat penarikan data BMKG (untuk status & pemantauan).
 *
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $analysis_at
 */
class BmkgFetchRun extends Model
{
    protected $fillable = [
        'dataset',
        'started_at',
        'finished_at',
        'villages_total',
        'villages_ok',
        'villages_not_found',
        'villages_failed',
        'slots_saved',
        'analysis_at',
        'status',
        'message',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'analysis_at' => 'datetime',
            'villages_total' => 'integer',
            'villages_ok' => 'integer',
            'villages_not_found' => 'integer',
            'villages_failed' => 'integer',
            'slots_saved' => 'integer',
        ];
    }
}
