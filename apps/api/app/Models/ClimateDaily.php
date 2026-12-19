<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cuaca harian per kecamatan dari sumber eksternal (estimasi reanalisis/satelit). */
class ClimateDaily extends Model
{
    protected $table = 'climate_daily';

    protected $fillable = [
        'district_id', 'date', 'source', 'rain_mm', 't_max_c', 't_min_c', 't_mean_c',
        'rh_mean_pct', 'wind_max_kmh', 'et0_mm', 'grid_lat', 'grid_lon',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'rain_mm' => 'float',
            't_max_c' => 'float',
            't_min_c' => 'float',
            't_mean_c' => 'float',
            'rh_mean_pct' => 'float',
            'wind_max_kmh' => 'float',
            'et0_mm' => 'float',
            'grid_lat' => 'float',
            'grid_lon' => 'float',
        ];
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }
}
