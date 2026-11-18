<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BpsRelease;
use App\Models\KsaMonthly;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/** Analitik/Evaluasi akurasi estimasi internal vs rilis BPS (P2-5). */
final class AnalyticsController extends Controller
{
    /** Beban kerja mitra tanpa data pribadi berlebih (P3-4). */
    public function mitraWorkload(): JsonResponse
    {
        // FIX-9: 3 query untuk seluruh mitra, bukan 1 + 2N (N+1).
        $mitras = User::role('petugas')->get(['id', 'mitra_code']);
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
