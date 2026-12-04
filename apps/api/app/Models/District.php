<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class District extends Model
{
    use HasFactory;

    protected $hidden = ['geom', 'centroid'];

    protected $fillable = [
        'code',
        'kemendagri_code',
        'regency_bps_code',
        'name',
        'mfd_period',
        'latitude',
        'longitude',
        'source',
        'source_feature_id',
        'lbs_ha',
        'lbs_source',
        'lbs_year',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'lbs_ha' => 'float',
            'lbs_year' => 'integer',
        ];
    }

    public function villages(): HasMany
    {
        return $this->hasMany(Village::class);
    }
}
