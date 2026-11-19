<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Satu harga bahan pokok dari sumber eksternal (mis. SISKAPERBAPO). */
class ExtPriceObservation extends Model
{
    protected $fillable = [
        'source', 'level', 'date', 'kabkota', 'market', 'source_item_id', 'item_name',
        'item_group', 'unit', 'kode', 'commodity', 'price',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'source_item_id' => 'integer',
            'price' => 'float',
        ];
    }
}
