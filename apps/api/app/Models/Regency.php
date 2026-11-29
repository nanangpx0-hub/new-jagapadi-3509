<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Master Kabupaten/Kota dari Master File Desa (MFD) BPS.
 *
 * @property int $id
 * @property string $code
 * @property string $province_code
 * @property string $name
 * @property string|null $mfd_period
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Regency extends Model
{
    protected $fillable = [
        'code',
        'province_code',
        'name',
        'mfd_period',
    ];

    /**
     * @return BelongsTo<Province, $this>
     */
    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class, 'province_code', 'code');
    }

    /**
     * @return HasMany<District, $this>
     */
    public function districts(): HasMany
    {
        return $this->hasMany(District::class, 'regency_bps_code', 'code');
    }
}
