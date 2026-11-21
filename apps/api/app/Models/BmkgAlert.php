<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Peringatan dini cuaca BMKG (CAP nowcasting) yang mengenai kecamatan di Jember.
 *
 * @property Carbon|null $sent_at
 * @property Carbon|null $effective_at
 * @property Carbon|null $expires_at
 * @property Carbon $fetched_at
 */
class BmkgAlert extends Model
{
    protected $fillable = [
        'identifier', 'cap_code', 'event', 'headline', 'description', 'severity', 'urgency',
        'certainty', 'sent_at', 'effective_at', 'expires_at', 'web', 'fetched_at',
    ];

    protected $hidden = ['area_geom'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'effective_at' => 'datetime',
            'expires_at' => 'datetime',
            'fetched_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<District, $this> */
    public function districts(): BelongsToMany
    {
        return $this->belongsToMany(District::class, 'bmkg_alert_districts')->withTimestamps();
    }

    /** @param Builder<BmkgAlert> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
