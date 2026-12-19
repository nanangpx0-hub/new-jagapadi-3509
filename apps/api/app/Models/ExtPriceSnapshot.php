<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Status tarik harga eksternal per tanggal & pasar (daftar pasar tercakup). */
class ExtPriceSnapshot extends Model
{
    protected $fillable = [
        'source', 'level', 'date', 'kabkota', 'market', 'markets', 'item_count',
        'status', 'raw_path', 'message', 'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'markets' => 'array',
            'item_count' => 'integer',
            'fetched_at' => 'datetime',
        ];
    }
}
