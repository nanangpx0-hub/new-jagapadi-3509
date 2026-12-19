<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Master Provinsi dari Master File Desa (MFD) BPS.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $mfd_period
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Province extends Model
{
    protected $fillable = [
        'code',
        'name',
        'mfd_period',
    ];

    /**
     * @return HasMany<Regency, $this>
     */
    public function regencies(): HasMany
    {
        return $this->hasMany(Regency::class, 'province_code', 'code');
    }
}
