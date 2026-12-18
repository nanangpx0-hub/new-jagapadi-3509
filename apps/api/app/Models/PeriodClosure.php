<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

class PeriodClosure extends Model
{
    protected $hidden = ['snapshot_payload'];

    protected $fillable = [
        'year', 'period_type', 'period_value', 'closed_by', 'closed_at',
        'reopened_by', 'reopened_at', 'note', 'snapshot_payload', 'snapshot_hash',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'closed_at' => 'datetime',
            'reopened_at' => 'datetime',
            'snapshot_payload' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** Ambil closure aktif untuk kombinasi year/type/value. */
    public static function active(?int $year, string $type, string $value): ?self
    {
        if ($year === null) {
            return null;
        }

        return self::where('year', $year)
            ->where('period_type', $type)
            ->where('period_value', $value)
            ->whereNull('reopened_at')
            ->first();
    }

    /** Apakah tanggal tersebut jatuh pada periode yang sedang ditutup? */
    public static function isDateClosed(string $date): bool
    {
        $carbon = Carbon::parse($date);
        $year = (int) $carbon->format('Y');
        $month = (string) $carbon->format('m');
        $quarter = 'Q'.(int) ceil((int) $month / 3);
        $subround = 'SR'.min(3, (int) ceil((int) $month / 4));
        $candidates = [
            ['year', (string) $year],
            ['quarter', $quarter],
            ['month', $year.'-'.$month],
            ['subround', $subround],
        ];

        foreach ($candidates as [$type, $value]) {
            if (self::active($year, $type, $value) !== null) {
                return true;
            }
        }

        return false;
    }
}
