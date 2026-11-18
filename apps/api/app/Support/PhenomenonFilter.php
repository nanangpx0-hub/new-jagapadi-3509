<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Satu sumber kebenaran filter periode & komoditas untuk seluruh rekap fenomena
 * (P0-2). Dipakai bersama oleh laporan, KSA, label periode, dan ekspor.
 *
 * Default: tahun berjalan dan komoditas `padi` — sama persis untuk kedua
 * populasi agar kolom matriks tidak berasal dari populasi yang berbeda.
 */
final class PhenomenonFilter
{
    private const ROMAN = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'];

    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const SUBROUND_MONTHS = [1 => 'Jan–Apr', 2 => 'Mei–Agu', 3 => 'Sep–Des'];

    public function __construct(
        public readonly int $year,
        public readonly string $commodity,
        public readonly ?int $month,
        public readonly ?int $subround,
        public readonly ?int $quarter,
        public readonly ?int $districtId,
        public readonly bool $onlyVerified,
        public readonly ?int $ownerId,
    ) {}

    /** Bangun filter sekaligus memvalidasi parameter permintaan. */
    public static function fromRequest(Request $request): self
    {
        $validated = Validator::make($request->query(), [
            'year' => ['sometimes', 'integer', 'between:2000,2100'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
            'subround' => ['sometimes', 'integer', 'between:1,3'],
            'quarter' => ['sometimes', 'integer', 'between:1,4'],
            'district_id' => ['sometimes', 'integer'],
            'commodity' => ['sometimes', 'string', 'max:50'],
            'include_unverified' => ['sometimes', 'boolean'],
            // Parameter lama — DEPRECATED, tetap diterima untuk kompatibilitas (P0-3).
            'only_verified' => ['sometimes', 'boolean'],
            'include_submitted' => ['sometimes', 'boolean'],
        ])->validate();

        if (isset($validated['subround'], $validated['quarter'])) {
            throw ValidationException::withMessages([
                'subround' => ['Subround dan triwulan tidak boleh digunakan bersamaan.'],
            ]);
        }

        // Default KBP (P0-3): HANYA Diverifikasi. Parameter lama tetap jadi alias.
        if (isset($validated['include_unverified'])) {
            $onlyVerified = ! (bool) $validated['include_unverified'];
        } elseif (isset($validated['include_submitted'])) {
            $onlyVerified = ! (bool) $validated['include_submitted'];
        } elseif (isset($validated['only_verified'])) {
            $onlyVerified = (bool) $validated['only_verified'];
        } else {
            $onlyVerified = true;
        }

        $user = $request->user();
        $ownerId = $user !== null && $user->hasRole('petugas') ? (int) $user->id : null;

        return new self(
            year: isset($validated['year']) ? (int) $validated['year'] : (int) now()->year,
            commodity: isset($validated['commodity'])
                ? self::normalizeCommodity((string) $validated['commodity'])
                : 'padi',
            month: isset($validated['month']) ? (int) $validated['month'] : null,
            subround: isset($validated['subround']) ? (int) $validated['subround'] : null,
            quarter: isset($validated['quarter']) ? (int) $validated['quarter'] : null,
            districtId: isset($validated['district_id']) ? (int) $validated['district_id'] : null,
            onlyVerified: $onlyVerified,
            ownerId: $ownerId,
        );
    }

    /** `all`/`semua` berarti tanpa filter komoditas; selain itu lowercase. */
    private static function normalizeCommodity(string $value): string
    {
        $value = strtolower(trim($value));

        return in_array($value, ['all', 'semua'], true) ? 'all' : $value;
    }

    /** Apakah filter komoditas dinonaktifkan (`?commodity=all`)? */
    public function isAllCommodities(): bool
    {
        return $this->commodity === 'all';
    }

    /** Salin filter dengan periode berbeda (untuk narasi komparatif P2-2). */
    public function withPeriod(int $year, ?int $month, ?int $subround, ?int $quarter): self
    {
        return new self(
            year: $year,
            commodity: $this->commodity,
            month: $month,
            subround: $subround,
            quarter: $quarter,
            districtId: $this->districtId,
            onlyVerified: $this->onlyVerified,
            ownerId: $this->ownerId,
        );
    }

    /** @return list<string> Status laporan yang diikutsertakan. */
    public function statuses(): array
    {
        $statuses = Report::AGGREGATABLE_STATUSES;
        if (! $this->onlyVerified) {
            $statuses[] = Report::STATUS_SUBMITTED;
        }

        return $statuses;
    }

    /** Label status data untuk ditampilkan pada respons & UI (P0-3). */
    public function dataStatus(): string
    {
        return $this->onlyVerified ? 'terverifikasi' : 'termasuk_belum_terverifikasi';
    }

    /** @return list<int>|null Bulan pada subround/quarter aktif, atau null bila tidak ada. */
    public function periodMonths(): ?array
    {
        if ($this->subround !== null && $this->subround >= 1 && $this->subround <= 3) {
            return range(($this->subround - 1) * 4 + 1, $this->subround * 4);
        }
        if ($this->quarter !== null && $this->quarter >= 1 && $this->quarter <= 4) {
            return range(($this->quarter - 1) * 3 + 1, $this->quarter * 3);
        }

        return null;
    }

    public function applyToReportQuery(Builder $query): void
    {
        $query->whereIn('status', $this->statuses())
            ->whereYear('report_date', $this->year);

        if ($this->commodity !== 'all') {
            // P0-2/P3-fix: laporan panen & OPT difilter ketat per komoditas,
            // sedangkan laporan infrastruktur/lingkungan yang bersifat umum
            // (commodity NULL / non_komoditas) tetap ikut terhitung.
            $query->where(function (Builder $q): void {
                $q->where('commodity', $this->commodity)
                    ->orWhere(function (Builder $sub): void {
                        $sub->whereIn('report_type', ['irrigation', 'weather', 'fertilizer', 'equipment'])
                            ->where(function (Builder $c): void {
                                $c->whereNull('commodity')
                                    ->orWhere('commodity', 'non_komoditas');
                            });
                    });
            });
        }

        if ($this->ownerId !== null) {
            $query->where('user_id', $this->ownerId);
        }
        if ($this->month !== null) {
            $query->whereMonth('report_date', $this->month);
        }
        if ($this->districtId !== null) {
            $query->where('district_id', $this->districtId);
        }
        $months = $this->periodMonths();
        if ($months !== null) {
            $query->where(function (Builder $q) use ($months): void {
                foreach ($months as $month) {
                    $q->orWhereMonth('report_date', $month);
                }
            });
        }
    }

    public function applyToKsaQuery(Builder $query): void
    {
        $query->where('year', $this->year);
        if (! $this->isAllCommodities()) {
            $query->where('commodity', $this->commodity);
        }

        if ($this->month !== null) {
            $query->where('month', $this->month);
        }
        if ($this->districtId !== null) {
            $query->where('district_id', $this->districtId);
        }
        $months = $this->periodMonths();
        if ($months !== null) {
            $query->whereBetween('month', [$months[0], $months[count($months) - 1]]);
        }
    }

    public function periodLabel(): string
    {
        if ($this->subround !== null && $this->subround >= 1 && $this->subround <= 3) {
            return 'Subround '.self::ROMAN[$this->subround]
                .' ('.self::SUBROUND_MONTHS[$this->subround].') '.$this->year;
        }
        if ($this->quarter !== null && $this->quarter >= 1 && $this->quarter <= 4) {
            return 'Triwulan '.self::ROMAN[$this->quarter].' '.$this->year;
        }
        if ($this->month !== null && $this->month >= 1 && $this->month <= 12) {
            return self::MONTHS[$this->month].' '.$this->year;
        }

        return 'Tahun '.$this->year;
    }
}
