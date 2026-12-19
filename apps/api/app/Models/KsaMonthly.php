<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KsaMonthly extends Model
{
    protected $table = 'ksa_monthly';

    protected $fillable = [
        'district_id',
        'year',
        'month',
        'commodity',
        'harvest_area_ha',
        'puso_area_ha',
        'bera_area_ha',
        'planted_area_ha',
        'estimated_production_ton',
        'source',
        'release_status',
        'released_at',
        'data_version',
        'imported_by',
        'imported_at',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'harvest_area_ha' => 'float',
            'puso_area_ha' => 'float',
            'bera_area_ha' => 'float',
            'planted_area_ha' => 'float',
            'estimated_production_ton' => 'float',
            'released_at' => 'date:Y-m-d',
            'imported_at' => 'datetime',
        ];
    }

    public function isSimulated(): bool
    {
        return $this->source === 'seeder_simulasi' || $this->release_status === 'simulasi';
    }

    /** @return BelongsTo<User, $this> */
    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    /** @return BelongsTo<District, $this> */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }
}
