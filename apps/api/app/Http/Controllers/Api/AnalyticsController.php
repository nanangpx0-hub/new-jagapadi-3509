<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BpsRelease;
use App\Models\KsaMonthly;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Analitik/Evaluasi akurasi estimasi internal vs rilis BPS (P2-5). */
final class AnalyticsController extends Controller
{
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
