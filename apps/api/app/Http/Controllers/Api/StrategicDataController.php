<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BpsFieldPhenomenon;
use App\Models\BpsRegionalStat;
use App\Models\District;
use App\Models\UbinanSample;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint baca data strategis BPS (statistik wilayah, peringkat Jatim, prakiraan panen,
 * neraca beras, agregat & titik ubinan, serta arsip fenomena KSA/Ubinan).
 */
final class StrategicDataController extends Controller
{
    /** GET /api/v1/reference/bps-stats */
    public function stats(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'indikator' => ['sometimes', 'string', 'max:60'],
            'komoditas' => ['sometimes', 'string', 'max:50'],
            'tahun' => ['sometimes', 'integer', 'between:2000,2100'],
            'tahun_dari' => ['sometimes', 'integer', 'between:2000,2100'],
            'tahun_sampai' => ['sometimes', 'integer', 'between:2000,2100'],
            'periode_jenis' => ['sometimes', 'string', 'in:bulan,subround,tahun'],
            'wilayah_kode' => ['sometimes', 'string', 'max:10'],
            'wilayah_level' => ['sometimes', 'string', 'in:prov,kab,kec'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $query = BpsRegionalStat::query()
            ->visibleFor($user)
            ->orderBy('tahun')
            ->orderBy('periode_jenis')
            ->orderBy('periode')
            ->orderBy('wilayah_kode');

        if (isset($validated['indikator'])) {
            $query->where('indikator', $validated['indikator']);
        }
        if (isset($validated['komoditas'])) {
            $query->where('komoditas', $validated['komoditas']);
        }
        if (isset($validated['tahun'])) {
            $query->where('tahun', (int) $validated['tahun']);
        }
        if (isset($validated['tahun_dari'])) {
            $query->where('tahun', '>=', (int) $validated['tahun_dari']);
        }
        if (isset($validated['tahun_sampai'])) {
            $query->where('tahun', '<=', (int) $validated['tahun_sampai']);
        }
        if (isset($validated['periode_jenis'])) {
            $query->where('periode_jenis', $validated['periode_jenis']);
        }
        if (isset($validated['wilayah_kode'])) {
            $query->where('wilayah_kode', $validated['wilayah_kode']);
        }
        if (isset($validated['wilayah_level'])) {
            $query->where('wilayah_level', $validated['wilayah_level']);
        }

        $rows = $query->limit(5000)->get([
            'id', 'wilayah_level', 'wilayah_kode', 'wilayah_nama',
            'indikator', 'komoditas', 'tahun', 'periode_jenis', 'periode',
            'nilai', 'satuan', 'status_rilis', 'data_version', 'source_file',
        ]);

        $hasProvisional = $rows->contains(
            static fn (BpsRegionalStat $r): bool => in_array($r->status_rilis, [BpsRegionalStat::STATUS_SEMENTARA, BpsRegionalStat::STATUS_POTENSI], true)
        );

        $sources = $rows->map(static fn (BpsRegionalStat $r): string => $r->source_file.' ('.$r->status_rilis.')')
            ->unique()->values()->all();

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => [
                'total' => $rows->count(),
                'has_provisional' => $hasProvisional,
                'sources' => array_slice($sources, 0, 10),
            ],
        ]);
    }

    /** GET /api/v1/reference/bps-stats/ranking */
    public function ranking(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'indikator' => ['sometimes', 'string', 'max:60'],
            'komoditas' => ['sometimes', 'string', 'max:50'],
            'tahun' => ['sometimes', 'integer', 'between:2000,2100'],
            'periode_jenis' => ['sometimes', 'string', 'in:bulan,subround,tahun'],
            'periode' => ['sometimes', 'integer', 'between:0,12'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $indikator = (string) ($validated['indikator'] ?? 'luas_panen_ha');
        $komoditas = (string) ($validated['komoditas'] ?? 'padi');
        $periodeJenis = (string) ($validated['periode_jenis'] ?? 'tahun');
        $periode = isset($validated['periode']) ? (int) $validated['periode'] : ($periodeJenis === 'tahun' ? 0 : 1);

        // Jika tahun tidak diisi, pilih tahun terbaru yang tersedia untuk parameter ini
        $tahun = isset($validated['tahun']) ? (int) $validated['tahun'] : (int) (BpsRegionalStat::query()
            ->visibleFor($user)
            ->where('wilayah_level', 'kab')
            ->where('indikator', $indikator)
            ->where('komoditas', $komoditas)
            ->where('periode_jenis', $periodeJenis)
            ->where('periode', $periode)
            ->max('tahun') ?? 2025);

        $rows = BpsRegionalStat::query()
            ->visibleFor($user)
            ->where('wilayah_level', 'kab')
            ->where('indikator', $indikator)
            ->where('komoditas', $komoditas)
            ->where('tahun', $tahun)
            ->where('periode_jenis', $periodeJenis)
            ->where('periode', $periode)
            ->orderByDesc('nilai')
            ->get(['wilayah_kode', 'wilayah_nama', 'nilai', 'satuan', 'status_rilis', 'data_version', 'source_file']);

        $totalJatim = (float) $rows->sum('nilai');
        $ranking = [];
        $jember = null;

        foreach ($rows as $idx => $row) {
            $rank = $idx + 1;
            $share = $totalJatim > 0 ? round(((float) $row->nilai / $totalJatim) * 100.0, 2) : 0.0;
            $item = [
                'rank' => $rank,
                'wilayah_kode' => $row->wilayah_kode,
                'wilayah_nama' => $row->wilayah_nama,
                'nilai' => (float) $row->nilai,
                'satuan' => $row->satuan,
                'share_pct' => $share,
                'status_rilis' => $row->status_rilis,
                'is_jember' => $row->wilayah_kode === '3509',
            ];
            $ranking[] = $item;
            if ($row->wilayah_kode === '3509') {
                $jember = $item;
            }
        }

        return response()->json([
            'status' => 'ok',
            'data' => [
                'ranking' => $ranking,
                'jember' => $jember,
                'total_jatim' => round($totalJatim, 4),
            ],
            'meta' => [
                'indikator' => $indikator,
                'komoditas' => $komoditas,
                'tahun' => $tahun,
                'periode_jenis' => $periodeJenis,
                'periode' => $periode,
                'total_kabkota' => count($ranking),
                'source_file' => $rows->first()?->source_file,
                'status_rilis' => $rows->first()?->status_rilis,
            ],
        ]);
    }

    /** GET /api/v1/analytics/harvest-outlook */
    public function harvestOutlook(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'wilayah_kode' => ['sometimes', 'string', 'max:10'],
            'komoditas' => ['sometimes', 'string', 'max:50'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $wilayahKode = (string) ($validated['wilayah_kode'] ?? '3509');
        $komoditas = (string) ($validated['komoditas'] ?? 'padi');

        $phaseIndicators = ['luas_generatif_ha', 'luas_v2_ha', 'luas_v1_ha'];

        $latest = BpsRegionalStat::query()
            ->visibleFor($user)
            ->where('wilayah_kode', $wilayahKode)
            ->where('komoditas', $komoditas)
            ->where('periode_jenis', 'bulan')
            ->whereIn('indikator', $phaseIndicators)
            ->orderByDesc('tahun')
            ->orderByDesc('periode')
            ->first(['tahun', 'periode', 'wilayah_nama', 'source_file', 'status_rilis', 'data_version']);

        if ($latest === null) {
            return response()->json([
                'status' => 'ok',
                'data' => [
                    'wilayah_kode' => $wilayahKode,
                    'bulan_dasar' => null,
                    'outlook' => [],
                ],
                'meta' => [
                    'metode' => 'Generatif -> potensi panen bulan+1; Vegetatif Akhir (V2) -> bulan+2; Vegetatif Awal (V1) -> bulan+3.',
                    'catatan' => 'Prakiraan indikatif berbasis luas fase tumbuh KSA, bukan angka resmi BPS.',
                ],
            ]);
        }

        $baseYear = (int) $latest->tahun;
        $baseMonth = (int) $latest->periode;

        $phaseRows = BpsRegionalStat::query()
            ->visibleFor($user)
            ->where('wilayah_kode', $wilayahKode)
            ->where('komoditas', $komoditas)
            ->where('periode_jenis', 'bulan')
            ->where('tahun', $baseYear)
            ->where('periode', $baseMonth)
            ->whereIn('indikator', $phaseIndicators)
            ->pluck('nilai', 'indikator')
            ->all();

        $mapping = [
            1 => ['indikator' => 'luas_generatif_ha', 'fase' => 'Generatif (G)'],
            2 => ['indikator' => 'luas_v2_ha', 'fase' => 'Vegetatif Akhir (V2)'],
            3 => ['indikator' => 'luas_v1_ha', 'fase' => 'Vegetatif Awal (V1)'],
        ];

        $baseDate = Carbon::createFromDate($baseYear, $baseMonth, 1);
        $outlook = [];

        foreach ($mapping as $offset => $info) {
            $targetDate = $baseDate->copy()->addMonths($offset);
            $tYear = (int) $targetDate->year;
            $tMonth = (int) $targetDate->month;

            $actual = BpsRegionalStat::query()
                ->visibleFor($user)
                ->where('wilayah_kode', $wilayahKode)
                ->where('komoditas', $komoditas)
                ->where('indikator', 'luas_panen_ha')
                ->where('periode_jenis', 'bulan')
                ->where('tahun', $tYear)
                ->where('periode', $tMonth)
                ->first(['nilai', 'status_rilis']);

            $potensiHa = isset($phaseRows[$info['indikator']]) ? round((float) $phaseRows[$info['indikator']], 2) : null;
            $aktualHa = $actual !== null ? round((float) $actual->nilai, 2) : null;

            $outlook[] = [
                'horizon_bulan' => $offset,
                'tahun' => $tYear,
                'bulan' => $tMonth,
                'fase_sumber' => $info['fase'],
                'indikator_sumber' => $info['indikator'],
                'potensi_luas_panen_ha' => $potensiHa,
                'luas_panen_aktual_ha' => $aktualHa,
                'status_aktual' => $actual?->status_rilis,
                'selisih_ha' => ($potensiHa !== null && $aktualHa !== null) ? round($aktualHa - $potensiHa, 2) : null,
            ];
        }

        return response()->json([
            'status' => 'ok',
            'data' => [
                'wilayah_kode' => $wilayahKode,
                'wilayah_nama' => $latest->wilayah_nama,
                'bulan_dasar' => sprintf('%04d-%02d', $baseYear, $baseMonth),
                'status_rilis' => $latest->status_rilis,
                'source_file' => $latest->source_file,
                'outlook' => $outlook,
            ],
            'meta' => [
                'metode' => 'Generatif (G) ≈ potensi panen bulan+1; Vegetatif Akhir (V2) ≈ bulan+2; Vegetatif Awal (V1) ≈ bulan+3.',
                'catatan' => 'Prakiraan indikatif berbasis luas fase tumbuh KSA, bukan angka resmi BPS.',
            ],
        ]);
    }

    /** GET /api/v1/analytics/rice-balance */
    public function riceBalance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tahun' => ['sometimes', 'integer', 'between:2018,2100'],
            'wilayah_kode' => ['sometimes', 'string', 'max:10'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $wilayahKode = (string) ($validated['wilayah_kode'] ?? '3509');

        $tahun = isset($validated['tahun']) ? (int) $validated['tahun'] : (int) (BpsRegionalStat::query()
            ->visibleFor($user)
            ->where('wilayah_kode', $wilayahKode)
            ->where('indikator', 'produksi_beras_ton')
            ->where('periode_jenis', 'bulan')
            ->max('tahun') ?? 2025);

        $produksi = BpsRegionalStat::query()
            ->visibleFor($user)
            ->where('wilayah_kode', $wilayahKode)
            ->where('indikator', 'produksi_beras_ton')
            ->where('komoditas', 'padi')
            ->where('periode_jenis', 'bulan')
            ->where('tahun', $tahun)
            ->get()
            ->keyBy('periode');

        // Ambil penduduk bulanan wilayah ini pada tahun diminta (fallback tahun terdekat bila belum ada)
        $pendudukYear = $tahun;
        $penduduk = BpsRegionalStat::query()
            ->where('wilayah_kode', $wilayahKode)
            ->where('indikator', 'penduduk_jiwa')
            ->where('periode_jenis', 'bulan')
            ->where('tahun', $pendudukYear)
            ->get()
            ->keyBy('periode');

        if ($penduduk->isEmpty()) {
            $nearestYear = BpsRegionalStat::query()
                ->where('wilayah_kode', $wilayahKode)
                ->where('indikator', 'penduduk_jiwa')
                ->where('periode_jenis', 'bulan')
                ->orderByRaw('ABS(tahun - ?)', [$tahun])
                ->value('tahun');
            if ($nearestYear !== null) {
                $pendudukYear = (int) $nearestYear;
                $penduduk = BpsRegionalStat::query()
                    ->where('wilayah_kode', $wilayahKode)
                    ->where('indikator', 'penduduk_jiwa')
                    ->where('periode_jenis', 'bulan')
                    ->where('tahun', $pendudukYear)
                    ->get()
                    ->keyBy('periode');
            }
        }

        // Ambil konsumsi beras per kapita per tahun Jawa Timur (35) untuk tahun diminta atau tahun terbaru
        $konsumsiRow = BpsRegionalStat::query()
            ->where('wilayah_kode', '35')
            ->where('indikator', 'konsumsi_beras_kg_kapita_tahun')
            ->where('tahun', '<=', $tahun)
            ->orderByDesc('tahun')
            ->first()
            ?? BpsRegionalStat::query()
                ->where('wilayah_kode', '35')
                ->where('indikator', 'konsumsi_beras_kg_kapita_tahun')
                ->orderByDesc('tahun')
                ->first();

        $konsumsiKgTahun = $konsumsiRow !== null ? (float) $konsumsiRow->nilai : null;
        $monthly = [];
        $totProduksi = 0.0;
        $totKebutuhanMatched = 0.0;
        $totKebutuhanSetahun = 0.0;
        $bulanProduksiTersedia = 0;
        $hasProvisional = false;

        for ($m = 1; $m <= 12; $m++) {
            /** @var BpsRegionalStat|null $pRow */
            $pRow = $produksi->get($m);
            /** @var BpsRegionalStat|null $popRow */
            $popRow = $penduduk->get($m);

            $prodTon = $pRow !== null ? round((float) $pRow->nilai, 2) : null;
            $popJiwa = $popRow !== null ? (int) round((float) $popRow->nilai) : null;
            // Kebutuhan bulanan (ton) = penduduk (jiwa) * (kg/kapita/tahun / 12) / 1000
            $kebTon = ($popJiwa !== null && $konsumsiKgTahun !== null)
                ? round(($popJiwa * ($konsumsiKgTahun / 12.0)) / 1000.0, 2)
                : null;
            $surplus = ($prodTon !== null && $kebTon !== null) ? round($prodTon - $kebTon, 2) : null;

            if ($kebTon !== null) {
                $totKebutuhanSetahun += $kebTon;
            }
            if ($prodTon !== null) {
                $totProduksi += $prodTon;
                $bulanProduksiTersedia++;
                if ($kebTon !== null) {
                    $totKebutuhanMatched += $kebTon;
                }
            }
            if ($pRow !== null && in_array($pRow->status_rilis, [BpsRegionalStat::STATUS_SEMENTARA, BpsRegionalStat::STATUS_POTENSI], true)) {
                $hasProvisional = true;
            }

            $monthly[] = [
                'bulan' => $m,
                'produksi_beras_ton' => $prodTon,
                'penduduk_jiwa' => $popJiwa,
                'kebutuhan_beras_ton' => $kebTon,
                'surplus_defisit_ton' => $surplus,
                'status_rilis' => $pRow?->status_rilis,
            ];
        }

        $kebutuhanBanding = $bulanProduksiTersedia > 0 ? $totKebutuhanMatched : $totKebutuhanSetahun;

        return response()->json([
            'status' => 'ok',
            'data' => [
                'wilayah_kode' => $wilayahKode,
                'tahun' => $tahun,
                'bulanan' => $monthly,
                'tahunan' => [
                    'produksi_beras_ton' => round($totProduksi, 2),
                    'kebutuhan_beras_ton' => round($kebutuhanBanding, 2),
                    'kebutuhan_beras_setahun_ton' => round($totKebutuhanSetahun, 2),
                    'surplus_defisit_ton' => round($totProduksi - $kebutuhanBanding, 2),
                    'bulan_produksi_tersedia' => $bulanProduksiTersedia,
                ],
            ],
            'meta' => [
                'has_provisional' => $hasProvisional,
                'konsumsi_kg_kapita_tahun' => $konsumsiKgTahun !== null ? round($konsumsiKgTahun, 2) : null,
                'konsumsi_tahun' => $konsumsiRow?->tahun,
                'konsumsi_sumber' => $konsumsiRow?->source_file,
                'penduduk_tahun_dipakai' => $pendudukYear,
                'penduduk_sumber' => $penduduk->first()?->source_file,
            ],
        ]);
    }

    /** GET /api/v1/reference/ubinan */
    public function ubinanSummary(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tahun' => ['sometimes', 'integer', 'between:2015,2100'],
            'subround' => ['sometimes', 'integer', 'between:1,3'],
            'komoditas_kode' => ['sometimes', 'string', 'max:50'],
            'district_id' => ['sometimes', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $isViewer = $user->requiresViewerPrivacy();
        $minCell = (int) config('bps.privacy.min_cell_count', 3);

        $query = UbinanSample::query()
            ->with('district:id,code,name')
            ->where('is_final', true)
            ->whereNotNull('provitas_ku_ha');

        if (isset($validated['tahun'])) {
            $query->where('tahun', (int) $validated['tahun']);
        }
        if (isset($validated['subround'])) {
            $query->where('subround', (int) $validated['subround']);
        }
        if (isset($validated['komoditas_kode'])) {
            $query->where('komoditas_kode', $validated['komoditas_kode']);
        }
        if (isset($validated['district_id'])) {
            $query->where('district_id', (int) $validated['district_id']);
        }

        $samples = $query->get(['district_id', 'komoditas_kode', 'subround', 'tahun', 'provitas_ku_ha']);

        $grouped = $samples->groupBy(
            static fn (UbinanSample $s): string => $s->district_id.'|'.$s->komoditas_kode.'|'.$s->subround.'|'.$s->tahun
        );

        $rows = [];
        foreach ($grouped as $group) {
            /** @var UbinanSample $first */
            $first = $group->first();
            $vals = $group->pluck('provitas_ku_ha')->map(static fn ($v): float => (float) $v)->sort()->values()->all();
            $n = count($vals);
            $suppressed = $isViewer && $n > 0 && $n < $minCell;

            $avg = $n > 0 ? round(array_sum($vals) / $n, 2) : null;
            $mid = intdiv($n, 2);
            $median = $n === 0 ? null : ($n % 2 === 1 ? round($vals[$mid], 2) : round(($vals[$mid - 1] + $vals[$mid]) / 2.0, 2));

            $rows[] = [
                'district_id' => $first->district_id,
                'district_code' => $first->district?->code,
                'district_name' => $first->district?->name,
                'tahun' => $first->tahun,
                'subround' => $first->subround,
                'komoditas_kode' => $first->komoditas_kode,
                'n_sampel' => $suppressed ? '<'.$minCell : $n,
                'rata_rata_ku_ha' => $suppressed ? null : $avg,
                'median_ku_ha' => $suppressed ? null : $median,
                'min_ku_ha' => $suppressed ? null : ($n > 0 ? round($vals[0], 2) : null),
                'maks_ku_ha' => $suppressed ? null : ($n > 0 ? round($vals[$n - 1], 2) : null),
                'suppressed' => $suppressed,
            ];
        }

        usort($rows, static fn (array $a, array $b): int => strcmp((string) $a['district_name'], (string) $b['district_name'])
            ?: ($a['subround'] <=> $b['subround']));

        return response()->json([
            'status' => 'ok',
            'data' => $rows,
            'meta' => [
                'total_groups' => count($rows),
                'total_samples' => $samples->count(),
                'privacy_threshold' => $isViewer ? $minCell : null,
            ],
        ]);
    }

    /** GET /api/v1/reference/ubinan/points */
    public function ubinanPoints(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tahun' => ['sometimes', 'integer', 'between:2015,2100'],
            'subround' => ['sometimes', 'integer', 'between:1,3'],
            'komoditas_kode' => ['sometimes', 'string', 'max:50'],
            'district_id' => ['sometimes', 'integer'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $isViewer = $user->requiresViewerPrivacy();
        $decimals = (int) config('bps.privacy.coord_decimals', 3);
        $minCell = (int) config('bps.privacy.min_cell_count', 3);

        $query = UbinanSample::query()
            ->with('district:id,code,name')
            ->where('is_final', true)
            ->whereNotNull('lat')
            ->whereNotNull('lon');

        if (isset($validated['tahun'])) {
            $query->where('tahun', (int) $validated['tahun']);
        }
        if (isset($validated['subround'])) {
            $query->where('subround', (int) $validated['subround']);
        }
        if (isset($validated['komoditas_kode'])) {
            $query->where('komoditas_kode', $validated['komoditas_kode']);
        }
        if (isset($validated['district_id'])) {
            $query->where('district_id', (int) $validated['district_id']);
        }

        $rawPoints = $query->limit(2000)->get([
            'id', 'tahun', 'subround', 'komoditas_kode', 'district_id',
            'bulan_panen', 'lat', 'lon', 'provitas_ku_ha', 'jenis_sampel',
        ]);

        // Hitung ukuran grup per (district, komoditas, subround, tahun) untuk supresi privasi viewer (UU 16/1997).
        /** @var array<string, int> $groupCounts */
        $groupCounts = [];
        if ($isViewer) {
            foreach ($rawPoints as $s) {
                $gKey = $s->district_id.'|'.$s->komoditas_kode.'|'.$s->subround.'|'.$s->tahun;
                $groupCounts[$gKey] = ($groupCounts[$gKey] ?? 0) + 1;
            }
        }

        $points = $rawPoints->map(static function (UbinanSample $s) use ($isViewer, $decimals, $minCell, $groupCounts): array {
            $lat = (float) $s->lat;
            $lon = (float) $s->lon;
            $suppressed = false;
            if ($isViewer) {
                $lat = round($lat, $decimals);
                $lon = round($lon, $decimals);
                $gKey = $s->district_id.'|'.$s->komoditas_kode.'|'.$s->subround.'|'.$s->tahun;
                $suppressed = ($groupCounts[$gKey] ?? 0) < $minCell;
            }

            return [
                'id' => $s->id,
                'tahun' => $s->tahun,
                'subround' => $s->subround,
                'komoditas_kode' => $s->komoditas_kode,
                'district_id' => $s->district_id,
                'district_name' => $s->district?->name,
                'bulan_panen' => $s->bulan_panen,
                'lat' => $lat,
                'lon' => $lon,
                'provitas_ku_ha' => $suppressed ? null : $s->provitas_ku_ha,
                'suppressed' => $suppressed,
                'jenis_sampel' => $s->jenis_sampel,
            ];
        })->values()->all();

        return response()->json([
            'status' => 'ok',
            'data' => $points,
            'meta' => [
                'total' => count($points),
                'coarsened' => $isViewer,
                'coord_decimals' => $isViewer ? $decimals : null,
                'privacy_threshold' => $isViewer ? $minCell : null,
            ],
        ]);
    }

    /** GET /api/v1/reference/bps-phenomena */
    public function bpsPhenomena(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sumber' => ['sometimes', 'string', 'in:ksa,ubinan'],
            'tahun' => ['sometimes', 'integer', 'between:2015,2100'],
            'district_id' => ['sometimes', 'integer'],
            'komoditas' => ['sometimes', 'string', 'max:50'],
            'q' => ['sometimes', 'string', 'max:100'],
        ]);

        /** @var User|null $user */
        $user = $request->user();
        $isViewer = $user !== null && $user->requiresViewerPrivacy();

        $query = BpsFieldPhenomenon::query()
            ->with('district:id,code,name')
            ->orderByDesc('tanggal_pelaksanaan')
            ->orderByDesc('submitted_at');

        if (isset($validated['sumber'])) {
            $query->where('sumber', $validated['sumber']);
        }
        if (isset($validated['tahun'])) {
            $query->whereYear('tanggal_pelaksanaan', (int) $validated['tahun']);
        }
        if (isset($validated['district_id'])) {
            $query->where('district_id', (int) $validated['district_id']);
        }
        if (isset($validated['komoditas'])) {
            $query->where('komoditas', $validated['komoditas']);
        }
        if (isset($validated['q']) && trim($validated['q']) !== '') {
            $term = '%'.strtolower(trim($validated['q'])).'%';
            $query->where(static function ($sub) use ($term): void {
                $sub->whereRaw('LOWER(COALESCE(fenomena_titik, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(fenomena_sekitar, \'\')) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(COALESCE(desa_nama, \'\')) LIKE ?', [$term]);
            });
        }

        $rows = $query->limit(500)->get([
            'id', 'sumber', 'tanggal_pelaksanaan', 'submitted_at', 'district_id',
            'kecamatan_nama', 'desa_nama', 'id_segmen', 'nks', 'jenis_sampel',
            'komoditas', 'fenomena_titik', 'fenomena_sekitar', 'source_file',
        ]);

        $items = [];
        foreach ($rows as $p) {
            /** @var District|null $dist */
            $dist = $p->getRelationValue('district');
            $tglRaw = $p->getAttribute('tanggal_pelaksanaan');
            $subRaw = $p->getAttribute('submitted_at');
            $items[] = [
                'id' => $p->id,
                'sumber' => $p->sumber,
                'tanggal_pelaksanaan' => $tglRaw instanceof Carbon ? $tglRaw->toDateString() : ($tglRaw !== null ? (string) $tglRaw : null),
                'submitted_at' => $subRaw instanceof Carbon ? $subRaw->toIso8601String() : ($subRaw !== null ? (string) $subRaw : null),
                'district_id' => $p->district_id,
                'district_name' => $dist !== null ? $dist->name : $p->kecamatan_nama,
                'desa_nama' => $p->desa_nama,
                'id_segmen' => $isViewer ? null : $p->id_segmen,
                'nks' => $isViewer ? null : $p->nks,
                'jenis_sampel' => $p->jenis_sampel,
                'komoditas' => $p->komoditas,
                'fenomena_titik' => $p->fenomena_titik,
                'fenomena_sekitar' => $p->fenomena_sekitar,
                'source_file' => $p->source_file,
            ];
        }

        return response()->json([
            'status' => 'ok',
            'data' => $items,
            'meta' => [
                'total' => count($items),
                'districts' => District::orderBy('name')->get(['id', 'name']),
            ],
        ]);
    }
}
