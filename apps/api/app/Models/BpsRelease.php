<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BpsRelease extends Model
{
    protected $fillable = [
        'indicator',
        'commodity',
        'year',
        'period',
        'value',
        'status',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'value' => 'float',
        ];
    }
}
