<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportHarvestDetail extends Model
{
    public $timestamps = false;

    protected $primaryKey = 'report_id';

    public $incrementing = false;

    protected $fillable = [
        'report_id',
        'commodity',
        'variety',
        'harvest_area_ha',
        'harvest_volume',
        'volume_unit',
        'productivity_ton_ha',
        'farmer_price_per_kg',
        'yield_type',
        'price_quality',
        'buyer_type',
        'measurement_method',
        'plot_weight_kg',
        'plot_size_m2',
        'productivity_ku_ha_gkg',
        'conversion_factor_used',
    ];

    protected function casts(): array
    {
        return [
            'harvest_area_ha' => 'float',
            'harvest_volume' => 'float',
            'productivity_ton_ha' => 'float',
            'farmer_price_per_kg' => 'float',
            'plot_weight_kg' => 'float',
            'plot_size_m2' => 'float',
            'productivity_ku_ha_gkg' => 'float',
            'conversion_factor_used' => 'float',
        ];
    }

    /** @return BelongsTo<Report, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class, 'report_id');
    }
}
