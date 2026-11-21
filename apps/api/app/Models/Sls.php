<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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
        'idsubsls',
        'kdsubsls',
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

    /**
     * Satu baris = satu sub-SLS. Bila hanya idsls yang diisi, baris dianggap sub-SLS "00".
     */
    protected static function booted(): void
    {
        static::creating(static function (Sls $sls): void {
            $sls->kdsubsls = (string) ($sls->kdsubsls ?: '00');
            $sls->idsubsls = (string) ($sls->idsubsls ?: $sls->idsls.$sls->kdsubsls);
        });
    }

    /** Hanya baris yang masih berlaku hari ini (belum dipensiunkan lewat valid_to). */
    public function scopeAktif(Builder $query): Builder
    {
        $today = now()->toDateString();

        return $query->where(static function (Builder $q) use ($today): void {
            $q->whereNull('valid_to')->orWhere('valid_to', '>=', $today);
        });
    }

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
