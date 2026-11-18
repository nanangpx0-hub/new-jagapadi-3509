<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sls extends Model
{
    protected $table = 'sls';

    protected $fillable = [
        'district_id',
        'village_id',
        'idsls',
        'period',
        'valid_from',
        'valid_to',
        'code',
        'name',
        'latitude',
        'longitude',
        'kk',
        'muatan',
        'luas',
    ];

    protected function casts(): array
    {
        return [
            'kk' => 'integer',
            'muatan' => 'integer',
            'latitude' => 'float',
            'longitude' => 'float',
            'luas' => 'float',
            'valid_from' => 'date:Y-m-d',
            'valid_to' => 'date:Y-m-d',
        ];
    }

    /** Periode SLS aktif terbaru (berlaku hari ini). */
    public static function activePeriod(): ?string
    {
        $today = now()->toDateString();

        return self::query()
            ->where(static function ($query) use ($today): void {
                $query->whereNull('valid_from')->orWhere('valid_from', '<=', $today);
            })
            ->where(static function ($query) use ($today): void {
                $query->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
            })
            ->max('period');
    }

    public function village(): BelongsTo
    {
        return $this->belongsTo(Village::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function reports(): HasMany
    {
        return $this->hasMany(Report::class);
    }
}
