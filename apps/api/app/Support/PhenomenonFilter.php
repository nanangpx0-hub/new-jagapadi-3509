<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Report;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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
        public readonly ?int $musimTanam = null,
        public readonly ?int $tahunMusim = null,
        public readonly ?string $rangeStart = null,
        public readonly ?string $rangeEnd = null,
    ) {}

    /** Bangun filter sekaligus memvalidasi parameter permintaan. */
    /**
     * @param  bool  $allowUnverified  Hanya untuk pemanggil internal khusus validator
     *                                 (monitoring verifikasi) yang perlu melihat antrean Submitted.
     */
    public static function fromRequest(Request $request, bool $allowUnverified = false): self
    {
        $validated = Validator::make($request->query(), [
            'year' => ['sometimes', 'integer', 'between:2000,2100'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
            'subround' => ['sometimes', 'integer', 'between:1,3'],
            'quarter' => ['sometimes', 'integer', 'between:1,4'],
            'musim_tanam' => ['sometimes', 'integer', 'between:1,3'],
            'tahun_musim' => ['sometimes', 'integer', 'between:2000,2100'],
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
        if (isset($validated['musim_tanam']) && (isset($validated['month'])
            || isset($validated['quarter']) || isset($validated['subround']))) {
            throw ValidationException::withMessages([
                'musim_tanam' => ['Musim tanam tidak boleh dikombinasikan dengan bulan, subround, atau triwulan.'],
            ]);
        }

        // Kebijakan validasi laporan: dashboard & agregat HANYA memuat laporan yang
        // sudah divalidasi (Diverifikasi/Diarsipkan). Parameter include_unverified,
        // include_submitted, dan only_verified tetap diterima demi kompatibilitas
        // klien lama, tetapi tidak lagi dapat memasukkan laporan belum tervalidasi.
        $onlyVerified = true;
        if ($allowUnverified && isset($validated['include_unverified'])) {
            $onlyVerified = ! (bool) $validated['include_unverified'];
        }

        $user = $request->user();
        $ownerId = $user !== null && $user->isFieldOfficerOnly() ? (int) $user->id : null;
        $musimTanam = isset($validated['musim_tanam']) ? (int) $validated['musim_tanam'] : null;
        $tahunMusim = isset($validated['tahun_musim']) ? (int) $validated['tahun_musim']
            : (isset($validated['year']) ? (int) $validated['year'] : (int) now()->year);
        $range = self::musimRange($musimTanam, $tahunMusim);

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
            musimTanam: $musimTanam,
            tahunMusim: $musimTanam !== null ? $tahunMusim : null,
            rangeStart: $range[0],
            rangeEnd: $range[1],
        );
    }

    /** @return array{0: string|null, 1: string|null} */
    private static function musimRange(?int $musim, int $year): array
    {
        if ($musim === null) {
            return [null, null];
        }
        $definisi = config('bps.calendar.musim_tanam.'.$musim, []);
        if (! is_array($definisi) || ! isset($definisi['start_month'], $definisi['end_month'])) {
            return [null, null];
        }
        // tahun_musim = tahun awal musim (MT I: Okt tahun N s.d. Mar tahun N+1).
        $startYear = $year;
        $endYear = $definisi['start_month'] > $definisi['end_month'] ? $year + 1 : $year;

        return [
            sprintf('%04d-%02d-01', $startYear, $definisi['start_month']),
            Carbon::create($endYear, $definisi['end_month'], 1)->endOfMonth()->toDateString(),
        ];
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

    /** Filter yang sama untuk musim tanam lain (tahun_musim = tahun awal musim). */
    public function withMusim(int $musim, int $tahunMusim): self
    {
        $range = self::musimRange($musim, $tahunMusim);

        return new self(
            year: $tahunMusim,
            commodity: $this->commodity,
            month: null,
            subround: null,
            quarter: null,
            districtId: $this->districtId,
            onlyVerified: $this->onlyVerified,
            ownerId: $this->ownerId,
            musimTanam: $musim,
            tahunMusim: $tahunMusim,
            rangeStart: $range[0],
            rangeEnd: $range[1],
        );
    }

    /**
     * Musim tanam sebelumnya secara kronologis. Urutan dalam satu tahun_musim N:
     * MT II (Apr–Jul N) → MT III (Agu–Sep N) → MT I (Okt N–Mar N+1) → MT II N+1.
     *
     * @return array{0: int, 1: int} [musim, tahun_musim]
     */
    public static function previousMusim(int $musim, int $tahunMusim): array
    {
        return match ($musim) {
            1 => [3, $tahunMusim],
            3 => [2, $tahunMusim],
            default => [1, $tahunMusim - 1],
        };
    }

    /** Periode tahun penuh (tanpa bulan/subround/triwulan/musim): tidak punya pembanding q-to-q. */
    public function isFullYear(): bool
    {
        return $this->month === null && $this->subround === null && $this->quarter === null && $this->musimTanam === null;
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
        // J-2: periode dihitung dari tanggal kejadian (COALESCE event_date, report_date)
        // dengan rentang tanggal agar index terpakai.
        $months = $this->month !== null
            ? [$this->month]
            : ($this->periodMonths() ?? range(1, 12));
        $query->whereIn('status', $this->statuses());
        if ($this->rangeStart !== null && $this->rangeEnd !== null) {
            $query->whereBetween(Report::referenceDateSql(), [$this->rangeStart, $this->rangeEnd]);
        } else {
            Report::applyReferencePeriod($query, $this->year, $months);
        }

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
        if ($this->districtId !== null) {
            $query->where('district_id', $this->districtId);
        }
    }

    public function applyToKsaQuery(Builder $query): void
    {
        if ($this->rangeStart !== null && $this->rangeEnd !== null) {
            $startYear = (int) substr($this->rangeStart, 0, 4);
            $startMonth = (int) substr($this->rangeStart, 5, 2);
            $endYear = (int) substr($this->rangeEnd, 0, 4);
            $endMonth = (int) substr($this->rangeEnd, 5, 2);
            if ($startYear === $endYear) {
                $query->where('year', $startYear)->whereBetween('month', [$startMonth, $endMonth]);
            } else {
                $query->where(static function (Builder $q) use ($startYear, $startMonth, $endYear, $endMonth): void {
                    $q->where(static function (Builder $q1) use ($startYear, $startMonth): void {
                        $q1->where('year', $startYear)->where('month', '>=', $startMonth);
                    })->orWhere(static function (Builder $q2) use ($endYear, $endMonth): void {
                        $q2->where('year', $endYear)->where('month', '<=', $endMonth);
                    });
                });
            }
        } else {
            $query->where('year', $this->year);
        }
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
        if ($this->musimTanam !== null && $this->tahunMusim !== null) {
            $definisi = config('bps.calendar.musim_tanam.'.$this->musimTanam, []);
            if (is_array($definisi) && isset($definisi['nama'])) {
                $label = $definisi['nama'].' '.$this->tahunMusim;
                if ($this->rangeStart !== null && $this->rangeEnd !== null
                    && substr($this->rangeStart, 0, 4) !== substr($this->rangeEnd, 0, 4)) {
                    $label .= '/'.substr($this->rangeEnd, 0, 4);
                }

                return $label;
            }
        }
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
