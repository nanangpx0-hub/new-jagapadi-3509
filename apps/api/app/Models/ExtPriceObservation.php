<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Satu harga bahan pokok dari sumber eksternal (mis. SISKAPERBAPO).
 *
 * @property Carbon $date
 * @property bool|null $is_outlier
 * @property string|null $outlier_reason
 */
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
