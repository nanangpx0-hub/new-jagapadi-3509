<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Riwayat penarikan data eksternal (harga, iklim). */
class ExtFetchRun extends Model
{
    protected $fillable = [
        'source', 'range_from', 'range_to', 'started_at', 'finished_at', 'total', 'ok',
        'empty', 'skipped', 'failed', 'rows_saved', 'status', 'message',
    ];

    protected function casts(): array
    {
        return [
            'range_from' => 'date:Y-m-d',
            'range_to' => 'date:Y-m-d',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'total' => 'integer',
            'ok' => 'integer',
            'empty' => 'integer',
            'skipped' => 'integer',
            'failed' => 'integer',
            'rows_saved' => 'integer',
        ];
    }
}
