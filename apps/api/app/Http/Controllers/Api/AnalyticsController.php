<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BpsRelease;
use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\User;
use App\Support\PhenomenonFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Analitik/Evaluasi akurasi estimasi internal vs rilis BPS (P2-5). */
final class AnalyticsController extends Controller
{
    /** Beban kerja mitra tanpa data pribadi berlebih (P3-4). */
    public function mitraWorkload(): JsonResponse
    {
        // FIX-9: 3 query untuk seluruh mitra, bukan 1 + 2N (N+1).
        // Pengawas (petugas + operator) bukan mitra, jadi tidak ikut direkap.
        $mitras = User::role('petugas')
            ->whereDoesntHave('roles', fn ($q) => $q->whereIn('name', Report::VALIDATOR_ROLES))
            ->where('institution', User::INSTITUTION_BPS)
            ->get(['id', 'mitra_code']);
        $allReports = Report::whereIn('user_id', $mitras->pluck('id'))
            ->get(['id', 'user_id', 'status', 'report_date'])
            ->groupBy('user_id');
        $verifiedIds = $allReports->flatten(1)
            ->whereIn('status', Report::AGGREGATABLE_STATUSES)
            ->pluck('id');
        $histories = ReportStatusHistory::whereIn('report_id', $verifiedIds)
            ->whereIn('to_status', [Report::STATUS_SUBMITTED, Report::STATUS_VERIFIED])
            ->orderBy('created_at')
            ->get(['report_id', 'to_status', 'created_at'])
            ->groupBy('report_id');

        /** @var list<array<string, mixed>> $rows */
        $rows = [];
        foreach ($mitras as $mitra) {
            $reports = $allReports->get($mitra->id, collect());
            /** @var array<string, int> $perBulan */
            $perBulan = [];
            foreach ($reports as $report) {
                $bulan = Carbon::parse((string) $report->report_date)->format('Y-m');
                $perBulan[$bulan] = ($perBulan[$bulan] ?? 0) + 1;
            }
            ksort($perBulan);

            $total = $reports->count();
            $ditolak = $reports->where('status', 'Ditolak')->count();
            /** @var list<float> $durasi */
            $durasi = [];
            foreach ($reports->whereIn('status', Report::AGGREGATABLE_STATUSES) as $report) {
                $riwayat = $histories->get($report->id, collect());
                $submitted = $riwayat->firstWhere('to_status', Report::STATUS_SUBMITTED);
                $verified = $riwayat->firstWhere('to_status', Report::STATUS_VERIFIED);
                if ($submitted !== null && $verified !== null && $verified->created_at !== null && $submitted->created_at !== null) {
                    $durasi[] = abs(Carbon::parse((string) $verified->created_at)
                        ->diffInHours(Carbon::parse((string) $submitted->created_at)));
                }
            }
            sort($durasi);
            $count = count($durasi);
            $median = $count === 0
                ? null
                : ($count % 2 === 1
                    ? $durasi[intdiv($count, 2)]
                    : round(($durasi[intdiv($count, 2) - 1] + $durasi[intdiv($count, 2)]) / 2, 2));

            $rows[] = [
                'mitra_code' => $mitra->mitra_code !== null
                    ? (string) $mitra->mitra_code
                    : 'MITRA-'.substr(hash('sha256', (string) $mitra->id), 0, 8),
                'total_laporan' => $total,
                'laporan_per_bulan' => $perBulan,
                'ditolak' => $ditolak,
                'tingkat_penolakan_pct' => $total > 0 ? round($ditolak / $total * 100, 2) : 0.0,
                'median_verifikasi_jam' => $median,
            ];
        }

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => ['total' => count($rows)],
        ]);
    }

    /**
     * Monitoring kelengkapan & ketepatan waktu pelaporan per kecamatan (J-7).
     * Query agregat — tanpa N+1.
     */
    public function monitoring(Request $request): JsonResponse
    {
        $validated = Validator::make($request->query(), [
            'year' => ['sometimes', 'integer', 'between:2000,2100'],
            'month' => ['sometimes', 'integer', 'between:1,12'],
            'quarter' => ['sometimes', 'integer', 'between:1,4'],
        ])->validate();
        $year = isset($validated['year']) ? (int) $validated['year'] : (int) now()->year;
        if (isset($validated['month']) && isset($validated['quarter'])) {
            throw ValidationException::withMessages([
                'month' => ['Bulan dan triwulan tidak boleh bersamaan.'],
            ]);
        }
        $months = isset($validated['quarter'])
            ? range(($validated['quarter'] - 1) * 3 + 1, (int) $validated['quarter'] * 3)
            : (isset($validated['month']) ? [(int) $validated['month']] : range(1, 12));

        $internalParams = [
            'year' => $year,
            'commodity' => 'all',
            'include_unverified' => 1,
        ];
        if (isset($validated['month'])) {
            $internalParams['month'] = (int) $validated['month'];
        }
        if (isset($validated['quarter'])) {
            $internalParams['quarter'] = (int) $validated['quarter'];
        }
        $monitoringRequest = Request::create('/api/phenomena/summary', 'GET', $internalParams);
        $filter = PhenomenonFilter::fromRequest($monitoringRequest, allowUnverified: true);
        $query = Report::query();
        $filter->applyToReportQuery($query);
        $reports = $query->get(['id', 'district_id', 'user_id', 'status', 'event_date', 'report_date', 'created_at']);
        $byDistrict = $reports->groupBy('district_id');

        $ids = $reports->pluck('id');
        $histories = ReportStatusHistory::whereIn('report_id', $ids)
            ->whereIn('to_status', [Report::STATUS_SUBMITTED, Report::STATUS_VERIFIED])
            ->get(['report_id', 'to_status', 'created_at'])
            ->groupBy('report_id');
        $ksa = KsaMonthly::where('year', $year)
            ->whereIn('month', $months)
            ->selectRaw('district_id, SUM(harvest_area_ha) AS panen, SUM(puso_area_ha) AS puso')
            ->groupBy('district_id')
            ->get()
            ->keyBy('district_id');
        $districts = District::orderBy('code')->get(['id', 'code', 'name']);

        $backlogLimit = now()->subDays((int) config('bps.monitoring.backlog_days'));
        $pering = [];
        $allLapor = [];
        $allVerifikasi = [];
        $totalBacklog = 0;
        $totalLaporan = 0;
        $totalTerverifikasi = 0;

        foreach ($districts as $district) {
            $rows = $byDistrict->get($district->id, collect());
            $total = $rows->count();
            $terverifikasi = $rows->where('status', Report::STATUS_VERIFIED)->count();
            $lapor = [];
            $verifikasi = [];
            $backlog = 0;
            foreach ($rows as $report) {
                $tanggalKejadian = $report->event_date ?? $report->report_date;
                if ($tanggalKejadian && $report->created_at) {
                    $lag = (int) floor(abs(Carbon::parse((string) $report->created_at)
                        ->diffInDays(Carbon::parse((string) $tanggalKejadian))));
                    // Abaikan lag tidak wajar (> batas kejadian) agar median tidak bias.
                    if ($lag <= (int) config('bps.period.max_event_lag_days')) {
                        $lapor[] = $lag;
                    }
                }
                if ($report->status === Report::STATUS_SUBMITTED
                    && $report->created_at && Carbon::parse((string) $report->created_at)->lt($backlogLimit)) {
                    $backlog++;
                }
                $riwayat = $histories->get($report->id, collect());
                $submitted = $riwayat->firstWhere('to_status', Report::STATUS_SUBMITTED);
                $verified = $riwayat->firstWhere('to_status', Report::STATUS_VERIFIED);
                if ($submitted && $verified && $submitted->created_at && $verified->created_at) {
                    $verifikasi[] = (int) floor(abs(Carbon::parse((string) $verified->created_at)
                        ->diffInDays(Carbon::parse((string) $submitted->created_at))));
                }
            }
            $allLapor = array_merge($allLapor, $lapor);
            $allVerifikasi = array_merge($allVerifikasi, $verifikasi);
            $totalBacklog += $backlog;
            $totalLaporan += $total;
            $totalTerverifikasi += $terverifikasi;
            $ksaRow = $ksa->get($district->id);
            $panen = $ksaRow ? (float) $ksaRow->getAttribute('panen') : 0.0;
            $puso = $ksaRow ? (float) $ksaRow->getAttribute('puso') : 0.0;

            $pering[] = [
                'district_id' => $district->id,
                'district_code' => (string) $district->code,
                'district_name' => (string) $district->name,
                'jumlah_laporan' => $total,
                'jumlah_terverifikasi' => $terverifikasi,
                'median_lag_lapor_hari' => $this->median($lapor),
                'median_lag_verifikasi_hari' => $this->median($verifikasi),
                'backlog_submitted' => $backlog,
                'ksa_luas_panen_ha' => round($panen, 2),
                'ksa_luas_puso_ha' => round($puso, 2),
                'silent' => $total === 0 && ($panen > 0 || $puso > 0),
            ];
        }

        return response()->json([
            'status' => 'ok',
            'data' => [
                'kecamatan' => $pering,
                'ringkasan' => [
                    'persen_kecamatan_terlapor' => $districts->count() > 0
                        ? round(collect($pering)->where('jumlah_laporan', '>', 0)->count() / $districts->count() * 100, 2) : 0.0,
                    'persen_laporan_terverifikasi' => $totalLaporan > 0
                        ? round($totalTerverifikasi / $totalLaporan * 100, 2) : 0.0,
                    'median_lag_lapor_hari' => $this->median($allLapor),
                    'median_lag_verifikasi_hari' => $this->median($allVerifikasi),
                    'total_backlog' => $totalBacklog,
                    'total_kecamatan' => $districts->count(),
                ],
            ],
        ]);
    }

    /** @param list<float|int> $values */
    private function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $count = count($values);
        $mid = intdiv($count, 2);

        return $count % 2 === 1
            ? (float) $values[$mid]
            : round(((float) $values[$mid - 1] + (float) $values[$mid]) / 2, 2);
    }

    /** @return array<int, int>|null */
    private function periodMonths(string $period): ?array
    {
        if (preg_match('/^Q([1-4])$/i', $period, $matches) === 1) {
            $q = (int) $matches[1];

            return range(($q - 1) * 3 + 1, $q * 3);
        }
        if (preg_match('/^SR([1-3])$/i', $period, $matches) === 1) {
            $sr = (int) $matches[1];

            return range(($sr - 1) * 4 + 1, $sr * 4);
        }

        return null;
    }

    public function accuracy(Request $request): JsonResponse
    {
        $validated = Validator::make($request->query(), [
            'year' => ['sometimes', 'integer', 'between:2000,2100'],
            'commodity' => ['sometimes', 'string', 'max:50'],
            'indicator' => ['sometimes', 'string', 'max:100'],
        ])->validate();

        $query = BpsRelease::query();
        if (isset($validated['year'])) {
            $query->where('year', (int) $validated['year']);
        }
        if (isset($validated['commodity'])) {
            $query->where('commodity', strtolower(trim((string) $validated['commodity'])));
        }
        if (isset($validated['indicator'])) {
            $query->where('indicator', strtolower(trim((string) $validated['indicator'])));
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = [];
        foreach ($query->orderBy('year')->orderBy('period')->orderBy('indicator')->get() as $release) {
            $months = $this->periodMonths((string) $release->period);
            $internal = null;
            if ($months !== null) {
                $ksa = KsaMonthly::where('year', $release->year)
                    ->where('commodity', $release->commodity)
                    ->whereIn('month', $months)
                    ->get(['harvest_area_ha', 'puso_area_ha', 'estimated_production_ton']);
                $harvest = (float) $ksa->sum('harvest_area_ha');
                $production = (float) $ksa->sum('estimated_production_ton');
                $internal = match ((string) $release->indicator) {
                    'luas_panen_ha' => $harvest,
                    'produksi_ton' => $production,
                    'puso_ha' => (float) $ksa->sum('puso_area_ha'),
                    'produktivitas_ton_ha' => $harvest > 0 ? $production / $harvest : null,
                    default => null,
                };
            }

            $bpsValue = (float) $release->value;
            $abs = $internal !== null ? round(abs($internal - $bpsValue), 4) : null;
            $persen = $internal !== null && $bpsValue > 0
                ? round(($internal - $bpsValue) / $bpsValue * 100, 2)
                : null;
            $rows[] = [
                'indikator' => $release->indicator,
                'komoditas' => $release->commodity,
                'tahun' => $release->year,
                'periode' => $release->period,
                'status' => $release->status,
                'sumber' => $release->source,
                'nilai_internal' => $internal !== null ? round($internal, 4) : null,
                'nilai_bps' => $bpsValue,
                'selisih_abs' => $abs,
                'selisih_persen' => $persen,
            ];
        }

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => ['total' => count($rows)],
        ]);
    }
}
