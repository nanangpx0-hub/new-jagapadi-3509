<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Nilai tabel dinamis WebAPI BPS (inflasi/IHK, dll.). */
class BpsIndicatorValue extends Model
{
    protected $fillable = [
        'domain', 'var_id', 'var_label', 'unit', 'vervar', 'vervar_label', 'turvar', 'turvar_label',
        'year', 'period', 'period_label', 'value', 'base_year', 'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'var_id' => 'integer',
            'year' => 'integer',
            'period' => 'integer',
            'value' => 'float',
            'base_year' => 'integer',
            'fetched_at' => 'datetime',
        ];
    }
}
