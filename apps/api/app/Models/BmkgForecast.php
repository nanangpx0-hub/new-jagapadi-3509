<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Slot prakiraan cuaca BMKG (3 jam) untuk satu desa. Sumber: BMKG.
 *
 * @property Carbon $valid_at
 * @property Carbon|null $analysis_at
 * @property Carbon $fetched_at
 */
class BmkgForecast extends Model
{
    protected $fillable = [
        'district_id',
        'village_id',
        'adm4',
        'valid_at',
        'analysis_at',
        't_c',
        'hu_pct',
        'tp_mm',
        'weather_code',
        'weather_desc',
        'ws_kmh',
        'wd',
        'tcc_pct',
        'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'valid_at' => 'datetime',
            'analysis_at' => 'datetime',
            'fetched_at' => 'datetime',
            't_c' => 'float',
            'hu_pct' => 'integer',
            'tp_mm' => 'float',
            'weather_code' => 'integer',
            'ws_kmh' => 'float',
            'tcc_pct' => 'integer',
        ];
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }
}
