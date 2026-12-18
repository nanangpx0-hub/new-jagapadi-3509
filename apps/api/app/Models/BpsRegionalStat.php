<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\BpsRegionCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BpsRegionalStat extends Model
{
    protected $table = 'bps_regional_stats';

    public const STATUS_ATAP = 'atap';

    public const STATUS_ASEM = 'asem';

    public const STATUS_SEMENTARA = 'sementara';

    public const STATUS_POTENSI = 'potensi';

    /** Status rilis resmi yang boleh dilihat peran viewer. */
    public const OFFICIAL_STATUSES = [self::STATUS_ATAP, self::STATUS_ASEM];

    protected $fillable = [
        'wilayah_level',
        'wilayah_kode',
        'wilayah_nama',
        'indikator',
        'komoditas',
        'tahun',
        'periode_jenis',
        'periode',
        'nilai',
        'satuan',
        'status_rilis',
        'data_version',
        'source_file',
        'source_sha256',
        'imported_by',
    ];

    protected function casts(): array
    {
        return [
            'tahun' => 'integer',
            'periode' => 'integer',
            'nilai' => 'float',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function importedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'imported_by');
    }

    /**
     * Filter visibilitas sesuai peran: viewer hanya melihat angka resmi (atap/asem),
     * bukan sementara/potensi.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleFor(Builder $query, ?User $user): Builder
    {
        if ($user !== null && $user->requiresViewerPrivacy()) {
            $query->whereIn('status_rilis', self::OFFICIAL_STATUSES);
        }

        return $query;
    }

    /**
     * Upsert satu baris dengan aturan presedensi status (atap > asem > sementara > potensi)
     * dan vintage versi. Mengembalikan 'inserted' | 'updated' | 'skipped'.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function upsertWithPrecedence(array $attributes): string
    {
        $existing = self::query()
            ->where('wilayah_level', $attributes['wilayah_level'])
            ->where('wilayah_kode', $attributes['wilayah_kode'])
            ->where('indikator', $attributes['indikator'])
            ->where('komoditas', $attributes['komoditas'])
            ->where('tahun', $attributes['tahun'])
            ->where('periode_jenis', $attributes['periode_jenis'])
            ->where('periode', $attributes['periode'])
            ->first();

        if ($existing === null) {
            self::create($attributes);

            return 'inserted';
        }

        if (! BpsRegionCode::shouldOverwrite(
            (string) $existing->status_rilis,
            (string) $existing->data_version,
            (string) $attributes['status_rilis'],
            (string) $attributes['data_version'],
        )) {
            return 'skipped';
        }

        $existing->fill($attributes);
        $existing->save();

        return 'updated';
    }
}
