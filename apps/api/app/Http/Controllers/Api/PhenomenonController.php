<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\Opt;
use App\Models\PeriodClosure;
use App\Models\Report;
use App\Models\ReportEquipmentDetail;
use App\Models\ReportFertilizerDetail;
use App\Models\ReportHarvestDetail;
use App\Models\ReportIrrigationDetail;
use App\Models\ReportPestDetail;
use App\Models\ReportWeatherDetail;
use App\Models\Sls;
use App\Models\User;
use App\Models\Village;
use App\Services\KsaCrossCheckService;
use App\Services\PdrbPhenomenonService;
use App\Services\PhenomenonNarrativeService;
use App\Services\PhenomenonXlsxExportService;
use App\Services\PrivacyService;
use App\Support\AreaDeduplicator;
use App\Support\PhenomenonFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PhenomenonController extends Controller
{
    public function __construct(
        private readonly KsaCrossCheckService $crossCheckService,
        private readonly AreaDeduplicator $areaDeduplicator,
        private readonly PdrbPhenomenonService $pdrbService,
        private readonly PhenomenonNarrativeService $narrativeService,
        private readonly PhenomenonXlsxExportService $xlsxExportService,
        private readonly PrivacyService $privacyService,
    ) {}

    /**
     * @param  array<string, mixed>  $fallback
     * @return array<string, mixed>
     */
    private function snapshotPart(PeriodClosure $closure, string $key, array $fallback): array
    {
        $raw = $closure->getAttributes()['snapshot_payload'] ?? null;
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) && is_array($decoded[$key] ?? null) ? $decoded[$key] : $fallback;
    }

    private function closedAtText(PeriodClosure $closure): ?string
    {
        $raw = $closure->closed_at;

        return $raw ? Carbon::parse((string) $raw)->toIso8601String() : null;
    }

    /** @param array<string, mixed> $live @param array<string, mixed> $snapshot */
    private function countChangedSubcategories(array $live, array $snapshot): int
    {
        $liveValues = array_column($live['subkategori'] ?? [], 'indikator_utama');
        $snapshotValues = array_column($snapshot['subkategori'] ?? [], 'indikator_utama');
        $berubah = 0;
        foreach ($liveValues as $index => $item) {
            $now = (float) ($item['nilai'] ?? 0);
            $before = (float) ($snapshotValues[$index]['nilai'] ?? 0);
            if (abs($now - $before) > 0.005) {
                $berubah++;
            }
        }

        return $berubah;
    }

    /** @return array{0: string, 1: string} Kunci periode untuk penutupan (J-3). */
    private function periodKey(PhenomenonFilter $filter): array
    {
        if ($filter->quarter !== null) {
            return ['quarter', 'Q'.$filter->quarter];
        }
        if ($filter->subround !== null) {
            return ['subround', 'SR'.$filter->subround];
        }
        if ($filter->month !== null) {
            return ['month', sprintf('%04d-%02d', $filter->year, $filter->month)];
        }

        return ['year', (string) $filter->year];
    }

    /** Template fenomena pendukung PDRB Lapangan Usaha A (P2-1). */
    public function pdrb(Request $request): JsonResponse
    {
        $validated = Validator::make($request->query(), [
            'year' => ['sometimes', 'integer', 'between:2000,2100'],
            'quarter' => ['required', 'integer', 'between:1,4'],
        ])->validate();

        $year = isset($validated['year']) ? (int) $validated['year'] : (int) now()->year;
        $quarter = (int) $validated['quarter'];
        $user = $request->user();
        $ownerId = $user !== null && $user->hasRole('petugas') ? (int) $user->id : null;

        $data = [
            'period_label' => 'Triwulan '.['I', 'II', 'III', 'IV'][$quarter - 1].' '.$year,
            'tahun' => $year,
            'triwulan' => $quarter,
            'subkategori' => $this->pdrbService->build($year, $quarter, $ownerId),
            'catatan' => (string) config('bps.ksa.level_note'),
        ];

        $closure = PeriodClosure::active($year, 'quarter', 'Q'.$quarter);
        $liveAllowed = $request->boolean('live') && $request->user()?->can('periods.close');
        if ($closure !== null && ! $liveAllowed) {
            $snapshot = $this->snapshotPart($closure, 'pdrb', $data);
            $data = array_merge($snapshot, [
                'period_closed' => true,
                'closed_at' => $this->closedAtText($closure),
                'snapshot_hash' => $closure->snapshot_hash,
                'live_delta' => ['subkategori_berubah' => $this->countChangedSubcategories($data, $snapshot)],
            ]);
        }

        return response()->json(['status' => 'ok', 'data' => $data]);
    }

    public function summary(Request $request): JsonResponse
    {
        $filter = PhenomenonFilter::fromRequest($request);
        $periodLabel = $filter->periodLabel();
        $reports = $this->periodReports($filter);
        $districts = District::orderBy('code')->get();
        $ksaByDistrict = $this->ksaByDistrict($filter);

        $crosscheck = $this->crossCheckService->check($districts, $reports, $ksaByDistrict);
        $anomaliesByDistrict = collect($crosscheck['anomalies'])->groupBy('district_id');
        $comparison = $this->comparisonMatrices($filter, $districts);
        // FIX-7: matriks sudah memuat narasi komparatif & anomali.
        $matrix = $this->buildMatrix($filter, $reports, $periodLabel, true, $districts, $anomaliesByDistrict, $comparison);
        $areaTotals = $this->areaDeduplicator->areas($reports);

        $ksaAnomalies = array_values(array_map(
            fn (array $row): array => [
                'district_id' => $row['district_id'],
                'district_code' => $row['district_code'],
                'district_name' => $row['district_name'],
                'ksa_puso_ha' => $row['ksa_puso_ha'],
            ],
            array_filter($matrix, fn (array $row): bool => $row['ksa_puso_ha'] > 0 && $row['total_reports'] === 0)
        ));

        $reporting = array_values(array_filter($matrix, fn (array $row): bool => $row['total_reports'] > 0));
        $blankSpots = array_values(array_map(
            fn (array $row): array => [
                'id' => $row['district_id'],
                'code' => $row['district_code'],
                'name' => $row['district_name'],
            ],
            array_filter($matrix, fn (array $row): bool => $row['total_reports'] === 0)
        ));

        $regencyHarvest = $this->weightedHarvestMetrics($reports->where('report_type', 'harvest'));

        $regency = [
            'district_id' => 0,
            'district_code' => '3509',
            'district_name' => 'Kabupaten Jember',
            'total_reports' => array_sum(array_column($matrix, 'total_reports')),
            'verified_reports' => array_sum(array_column($matrix, 'verified_reports')),
            'pest_count' => array_sum(array_column($matrix, 'pest_count')),
            'irrigation_count' => array_sum(array_column($matrix, 'irrigation_count')),
            'fertilizer_count' => array_sum(array_column($matrix, 'fertilizer_count')),
            'harvest_count' => array_sum(array_column($matrix, 'harvest_count')),
            'weather_count' => array_sum(array_column($matrix, 'weather_count')),
            'equipment_count' => array_sum(array_column($matrix, 'equipment_count')),
            'affected_pest_ha' => round(array_sum(array_column($matrix, 'affected_pest_ha')), 2),
            'impacted_weather_ha' => round(array_sum(array_column($matrix, 'impacted_weather_ha')), 2),
            'harvest_area_ha' => round(array_sum(array_column($matrix, 'harvest_area_ha')), 2),
            'avg_productivity_ton_ha' => $regencyHarvest['productivity_ton_ha'],
            'avg_productivity_ku_ha_gkg' => $regencyHarvest['productivity_ku_ha_gkg'],
            'avg_farmer_price_rp' => $regencyHarvest['farmer_price_rp'],
            'above_etl_count' => array_sum(array_column($matrix, 'above_etl_count')),
            'ksa_harvest_ha' => round(array_sum(array_column($matrix, 'ksa_harvest_ha')), 2),
            'ksa_puso_ha' => round(array_sum(array_column($matrix, 'ksa_puso_ha')), 2),
            'ksa_production_ton' => round(array_sum(array_column($matrix, 'ksa_production_ton')), 2),
            'raw_sum_ha' => $areaTotals['raw_sum'],
            'dedup_ha' => $areaTotals['dedup'],
        ];

        $narratives = array_map(
            static fn (array $row): array => [
                'district_id' => $row['district_id'],
                'district_code' => $row['district_code'],
                'district_name' => $row['district_name'],
                'narrative' => $row['narrative'],
            ],
            $reporting
        );
        $narratives[] = [
            'district_id' => 0,
            'district_code' => '3509',
            'district_name' => 'Kabupaten Jember',
            'narrative' => $this->narrativeService->generate(
                $regency,
                $periodLabel,
                $comparison['previous_regency'],
                $comparison['year_ago_regency'],
                $crosscheck['anomalies'],
                true,
                $comparison['previous_label'],
                $comparison['year_ago_label']
            ),
        ];

        // P3-2/FIX-4: ambang agregasi minimum untuk viewer/kanal publik.
        if ($request->user()?->hasRole('viewer')) {
            $matrix = $this->privacyService->applyAggregationThreshold($matrix);
            $suppressedIds = collect($matrix)
                ->where('suppressed', true)
                ->pluck('district_id')
                ->all();
            $narratives = array_map(
                static function (array $narrative) use ($suppressedIds): array {
                    if (in_array($narrative['district_id'], $suppressedIds, true)) {
                        $narrative['narrative'] = PrivacyService::SUPPRESSED_NARRATIVE;
                    }

                    return $narrative;
                },
                $narratives
            );
        }

        $data = [
            'period_label' => $periodLabel,
            'data_status' => $filter->dataStatus(),
            'coverage' => [
                'total_districts' => $districts->count(),
                'reporting_districts' => count($reporting),
                'blank_spot_districts' => $blankSpots,
            ],
            'matrix' => $matrix,
            'regency' => $regency,
            'ksa_anomalies' => $ksaAnomalies,
            'ksa_crosscheck' => $crosscheck['anomalies'],
            'ksa_crosscheck_notes' => $crosscheck['notes'],
            'raw_sum_ha' => $areaTotals['raw_sum'],
            'dedup_ha' => $areaTotals['dedup'],
            'ksa_meta' => $this->ksaMeta($filter),
            'harga_produsen' => $this->producerPrices($reports),
            'ksa_level_note' => (string) config('bps.ksa.level_note'),
            'narratives' => $narratives,
        ];

        // J-3: periode tertutup mengembalikan snapshot, bukan data live.
        $liveAllowed = $request->boolean('live') && $request->user()?->can('periods.close');
        [$type, $value] = $this->periodKey($filter);
        $closure = PeriodClosure::active($filter->year, $type, $value);
        if ($closure !== null && ! $liveAllowed) {
            $snapshot = $this->snapshotPart($closure, 'summary', $data);
            $data = array_merge($snapshot, [
                'period_closed' => true,
                'closed_at' => $this->closedAtText($closure),
                'snapshot_hash' => $closure->snapshot_hash,
                'live_delta' => [
                    'total_laporan' => (int) $data['regency']['total_reports']
                        - (int) ($snapshot['regency']['total_reports'] ?? 0),
                    'luas_panen_ha' => round(
                        (float) $data['regency']['harvest_area_ha']
                        - (float) ($snapshot['regency']['harvest_area_ha'] ?? 0), 2),
                ],
            ]);
        }

        return response()->json(['status' => 'ok', 'data' => $data]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filter = PhenomenonFilter::fromRequest($request);
        $periodLabel = $filter->periodLabel();
        $reports = $this->periodReports($filter);
        $withMetadata = $request->boolean('with_metadata', true);
        [$closureType, $closureValue] = $this->periodKey($filter);
        $closure = PeriodClosure::active($filter->year, $closureType, $closureValue);
        $closureMeta = $closure === null ? null : [
            'closed_at' => $this->closedAtText($closure),
            'snapshot_hash' => $closure->snapshot_hash,
        ];

        /**
         * P0-5: viewer hanya boleh menerima data agregat. Petugas tetap mendapat
         * data mikro miliknya sendiri (kompatibilitas PRD §3.2).
         */
        $user = $request->user();
        $canMicrodata = $user !== null
            && ($user->can('exports.microdata') || $user->hasRole('petugas'));

        if ($canMicrodata) {
            $headers = [
                'Kode Kecamatan', 'Nama Kecamatan', 'Kode Desa', 'Nama Desa', 'ID SLS',
                'Nomor Laporan', 'Tanggal', 'Subround', 'Triwulan', 'Domain', 'Komoditas',
                'Segmen KSA', 'Fase KSA', 'Dampak Statistik', 'Ringkasan Detail',
                'Luas Terdampak OPT (Ha)', 'Luas Terdampak Cuaca (Ha)', 'Luas Panen (Ha)',
                'Status', 'Narasi',
            ];
            // FIX-7: gunakan matriks yang sudah memuat narasi komparatif.
            $districts = District::orderBy('code')->get();
            $anomaliesByDistrict = collect(
                $this->crossCheckService->check($districts, $reports, $this->ksaByDistrict($filter))['anomalies']
            )->groupBy('district_id');
            $matrix = $this->buildMatrix($filter, $reports, $periodLabel, true, $districts, $anomaliesByDistrict);
            $narratives = [];
            foreach ($matrix as $row) {
                $narratives[$row['district_id']] = $row['narrative'];
            }
            $filename = 'rekap-fenomena-bps-'.now()->format('Ymd-His').'.csv';

            return response()->stream(function () use ($reports, $narratives, $headers, $periodLabel, $withMetadata, $closureMeta): void {
                $handle = fopen('php://output', 'w');
                if ($handle === false) {
                    return;
                }
                fwrite($handle, "\xEF\xBB\xBF"); // BOM UTF-8 agar rapi di Excel Indonesia
                if ($withMetadata) {
                    $this->writeCsvMetadata($handle, $periodLabel, $closureMeta);
                }
                fputcsv($handle, $headers);
                foreach ($reports as $report) {
                    fputcsv($handle, [
                        $this->districtCode($report),
                        $this->districtName($report),
                        $this->villageCode($report),
                        $this->villageName($report),
                        $this->slsId($report),
                        $report->report_number ?? '',
                        $report->report_date ? Carbon::parse((string) $report->report_date)->format('Y-m-d') : '',
                        'SR '.$this->roman((int) $report->subround),
                        'Tw '.$this->roman((int) $report->quarter),
                        $report->report_type,
                        $report->commodity ?? '',
                        $report->ksa_segment_code ?? '',
                        $report->ksa_phase ?? '',
                        is_array($report->statistical_impacts) ? implode('; ', $report->statistical_impacts) : '',
                        $this->detailSummary($report),
                        ...$this->areaColumns($report),
                        $report->status,
                        $narratives[$report->district_id] ?? '',
                    ]);
                }
                fclose($handle);
            }, 200, $this->csvHeaders($filename));
        }

        // Ekspor agregat untuk viewer (tanpa nomor laporan, koordinat, atau identitas).
        $headers = [
            'Kode Kecamatan', 'Nama Kecamatan', 'Total Laporan', 'Terverifikasi',
            'Luas OPT (Ha)', 'Luas Cuaca (Ha)', 'Luas Panen (Ha)',
            'Panen KSA (Ha)', 'Puso KSA (Ha)', 'Produktivitas (ton/ha)', 'Harga Petani (Rp)',
        ];
        $districts = District::orderBy('code')->get();
        $matrix = $this->buildMatrix($filter, $reports, $periodLabel, true, $districts);
        if ($user !== null && $user->hasRole('viewer')) {
            $matrix = $this->privacyService->applyAggregationThreshold($matrix);
        }
        $filename = 'rekap-fenomena-agregat-'.now()->format('Ymd-His').'.csv';

        return response()->stream(function () use ($matrix, $headers, $periodLabel, $withMetadata): void {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }
            fwrite($handle, "\xEF\xBB\xBF");
            if ($withMetadata) {
                $this->writeCsvMetadata($handle, $periodLabel);
            }
            fputcsv($handle, $headers);
            foreach ($matrix as $row) {
                fputcsv($handle, [
                    $row['district_code'],
                    $row['district_name'],
                    $row['total_reports'],
                    $row['verified_reports'],
                    $row['affected_pest_ha'],
                    $row['impacted_weather_ha'],
                    $row['harvest_area_ha'],
                    $row['ksa_harvest_ha'],
                    $row['ksa_puso_ha'],
                    $row['avg_productivity_ton_ha'] ?? '',
                    $row['avg_farmer_price_rp'] ?? '',
                ]);
            }
            fclose($handle);
        }, 200, $this->csvHeaders($filename));
    }

    /** Ekspor XLSX multi-sheet (P2-3). */
    public function exportXlsx(Request $request): StreamedResponse
    {
        $filter = PhenomenonFilter::fromRequest($request);
        $periodLabel = $filter->periodLabel();
        $reports = $this->periodReports($filter);
        $districts = District::orderBy('code')->get();
        $crosscheck = $this->crossCheckService->check($districts, $reports, $this->ksaByDistrict($filter));
        $anomaliesByDistrict = collect($crosscheck['anomalies'])->groupBy('district_id');
        $comparison = $this->comparisonMatrices($filter, $districts);
        $matrix = $this->buildMatrix($filter, $reports, $periodLabel, true, $districts, $anomaliesByDistrict, $comparison);
        $ksaMeta = $this->ksaMeta($filter);

        /** @var User|null $user */
        $user = $request->user();
        $canMicrodata = $user !== null
            && ($user->can('exports.microdata') || $user->hasRole('petugas'));
        if ($user !== null && $user->hasRole('viewer')) {
            $matrix = $this->privacyService->applyAggregationThreshold($matrix);
        }

        $metadata = [
            ['Sumber', 'JAGAPADI v3 — laporan lapangan terverifikasi & data KSA'],
            ['Periode', $periodLabel],
            ['Status data', $filter->dataStatus()],
            ['Sumber KSA', $ksaMeta['source'] ?? '—'],
            ['Status rilis KSA', $ksaMeta['release_status'] ?? '—'],
            ['Versi KSA', $ksaMeta['data_version'] ?? '—'],
            ['Data KSA simulasi', $ksaMeta['is_simulated'] ? 'YA — bukan angka BPS' : 'TIDAK'],
            ['Luas mentah (Ha)', $this->areaDeduplicator->areas($reports)['raw_sum']],
            ['Luas setelah deduplikasi (Ha)', $this->areaDeduplicator->areas($reports)['dedup']],
            ['Tanggal tarik', now()->format('Y-m-d H:i:s')],
            ['Disclaimer', (string) config('bps.ksa.level_note')],
        ];

        [$closureType, $closureValue] = $this->periodKey($filter);
        $closure = PeriodClosure::active($filter->year, $closureType, $closureValue);
        if ($closure !== null) {
            $metadata[] = ['Periode ditutup', $this->closedAtText($closure) ?? ''];
            $metadata[] = ['Snapshot hash', $closure->snapshot_hash];
        }

        $matrixHeaders = [
            'Kode Kecamatan', 'Nama Kecamatan', 'Total Laporan', 'Terverifikasi',
            'Luas Terdampak OPT (Ha)', 'Luas Terdampak Cuaca (Ha)', 'Luas Panen (Ha)',
            'Panen KSA (Ha)', 'Puso KSA (Ha)', 'Produktivitas (ku/ha GKG)', 'Harga Petani (Rp)',
        ];
        $matrixRows = array_map(static fn (array $row): array => [
            $row['district_code'], $row['district_name'], $row['total_reports'], $row['verified_reports'],
            $row['affected_pest_ha'], $row['impacted_weather_ha'], $row['harvest_area_ha'],
            $row['ksa_harvest_ha'], $row['ksa_puso_ha'],
            $row['avg_productivity_ku_ha_gkg'] ?? $row['avg_productivity_ton_ha'] ?? '',
            $row['avg_farmer_price_rp'] ?? '',
        ], $matrix);

        $microHeaders = [
            'Kode Mitra (anonim)', 'Kode Kecamatan', 'Nama Kecamatan', 'Kode Desa', 'ID SLS',
            'Nomor Laporan', 'Tanggal', 'Domain', 'Komoditas',
            'Luas Terdampak OPT (Ha)', 'Luas Terdampak Cuaca (Ha)', 'Luas Panen (Ha)',
            'Segmen KSA', 'Fase KSA', 'Dampak Statistik', 'Status', 'Verifikator', 'Waktu Verifikasi',
        ];
        /** @var list<list<mixed>> $microRows */
        $microRows = [];
        if ($canMicrodata) {
            foreach ($reports as $report) {
                $areas = $this->areaColumns($report);
                $microRows[] = [
                    'MITRA-'.substr(hash('sha256', (string) $report->user_id), 0, 10),
                    $this->districtCode($report), $this->districtName($report),
                    $this->villageCode($report), $this->slsId($report),
                    $report->report_number ?? '',
                    $report->report_date ? Carbon::parse((string) $report->report_date)->format('Y-m-d') : '',
                    $report->report_type, $report->commodity ?? '',
                    $areas[0], $areas[1], $areas[2],
                    $report->ksa_segment_code ?? '', $report->ksa_phase ?? '',
                    is_array($report->statistical_impacts) ? implode('; ', $report->statistical_impacts) : '',
                    $report->status,
                    $this->verifierName($report),
                    $report->verified_at ? Carbon::parse((string) $report->verified_at)->format('Y-m-d H:i:s') : '',
                ];
            }
        } else {
            $microRows[] = ['Data mikro tidak tersedia untuk peran pengguna ini.'];
        }

        /** @var list<list<mixed>> $narrativeRows */
        $narrativeRows = array_map(static fn (array $row): array => [
            $row['district_code'], $row['district_name'], $row['narrative'],
        ], $matrix);

        // FIX-7: baris narasi tingkat kabupaten (sebelumnya tidak ada di XLSX).
        // Nilai sel tersupresi (viewer) berupa string "<3" — abaikan saat menjumlahkan.
        $numericSum = static fn (array $rows, string $field): float => array_sum(array_map(
            static fn ($value): float => is_numeric($value) ? (float) $value : 0.0,
            array_column($rows, $field)
        ));
        $regencyRow = [
            'district_id' => 0, 'district_code' => '3509', 'district_name' => 'Kabupaten Jember',
            'total_reports' => $numericSum($matrix, 'total_reports'),
            'pest_count' => $numericSum($matrix, 'pest_count'),
            'weather_count' => $numericSum($matrix, 'weather_count'),
            'harvest_count' => $numericSum($matrix, 'harvest_count'),
            'above_etl_count' => $numericSum($matrix, 'above_etl_count'),
            'affected_pest_ha' => round($numericSum($matrix, 'affected_pest_ha'), 2),
            'impacted_weather_ha' => round($numericSum($matrix, 'impacted_weather_ha'), 2),
            'harvest_area_ha' => round($numericSum($matrix, 'harvest_area_ha'), 2),
            'raw_sum_ha' => $this->areaDeduplicator->areas($reports)['raw_sum'],
            'dedup_ha' => $this->areaDeduplicator->areas($reports)['dedup'],
            'avg_productivity_ku_ha_gkg' => null,
            'avg_productivity_ton_ha' => null,
            'avg_farmer_price_rp' => null,
        ];
        $narrativeRows[] = [
            '3509', 'Kabupaten Jember',
            $this->narrativeService->generate(
                $regencyRow,
                $periodLabel,
                $comparison['previous_regency'],
                $comparison['year_ago_regency'],
                $crosscheck['anomalies'],
                true,
                $comparison['previous_label'],
                $comparison['year_ago_label']
            ),
        ];

        $anomalyHeaders = ['Kode Kecamatan', 'Nama Kecamatan', 'Tipe', 'Keparahan', 'Nilai KSA', 'Nilai Lapangan', 'Ambang', 'Penjelasan'];
        /** @var list<list<mixed>> $anomalyRows */
        $anomalyRows = array_map(static fn (array $a): array => [
            $a['district_code'], $a['district_name'], $a['type'], $a['severity'],
            $a['ksa_value'], $a['field_value'], $a['threshold'], $a['explanation'],
        ], $crosscheck['anomalies']);

        $quarter = $filter->quarter ?? ($filter->month !== null ? (int) ceil($filter->month / 3) : 1);
        $pdrbHeaders = ['Kode', 'Subkategori', 'Komoditas', 'Cakupan', 'Indikator Utama', 'Nilai', 'Satuan', 'Sumber Nilai', 'q-to-q (%)', 'y-on-y (%)', 'Penyebab Rinci', 'Sumber Laporan'];
        /** @var list<list<mixed>> $pdrbRows */
        $pdrbRows = [];
        $pdrbOwnerId = $user !== null && $user->hasRole('petugas') ? (int) $user->id : null;
        foreach ($this->pdrbService->build($filter->year, $quarter, $pdrbOwnerId) as $item) {
            $rinci = array_map(
                static fn (array $r): string => $r['penyebab'].' ('.$r['jumlah_laporan'].' laporan, '.$r['luas_ha'].' Ha)',
                $item['penyebab_rinci'] ?? []
            );
            $pdrbRows[] = [
                $item['kode'], $item['nama'], implode(', ', $item['komoditas']),
                $item['cakupan'] ?? 'tercakup',
                $item['indikator_utama']['nama'], $item['indikator_utama']['nilai'], $item['indikator_utama']['satuan'],
                $item['indikator_utama']['sumber_nilai'],
                $item['perubahan']['luas_panen_q_to_q']['persen'] ?? '',
                $item['perubahan']['luas_panen_y_on_y']['persen'] ?? '',
                implode('; ', $rinci), implode(', ', $item['sumber']),
            ];
        }

        return $this->xlsxExportService->stream([
            'metadata' => $metadata,
            'matrix_headers' => $matrixHeaders,
            'matrix_rows' => $matrixRows,
            'micro_headers' => $microHeaders,
            'micro_rows' => $microRows,
            'anomaly_headers' => $anomalyHeaders,
            'anomaly_rows' => $anomalyRows,
            'pdrb_headers' => $pdrbHeaders,
            'pdrb_rows' => $pdrbRows,
            'narrative_rows' => $narrativeRows,
        ]);
    }

    /** Baris metadata di awal CSV (P0-6, J-3). @param resource $handle @param array<string, string>|null $closureMeta */
    private function writeCsvMetadata($handle, string $periodLabel, ?array $closureMeta = null): void
    {
        fputcsv($handle, ['Periode', $periodLabel]);
        fputcsv($handle, ['Status data', 'Bahan analisis — periksa label status pada rekap']);
        fputcsv($handle, ['Catatan KSA', (string) config('bps.ksa.level_note')]);
        if ($closureMeta !== null) {
            fputcsv($handle, ['Periode ditutup', $closureMeta['closed_at'] ?? '']);
            fputcsv($handle, ['Snapshot hash', $closureMeta['snapshot_hash'] ?? '']);
        }
    }

    /** @return array<string, string> */
    private function csvHeaders(string $filename): array
    {
        return [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ];
    }

    /**
     * Query KSA sesuai filter bersama (P0-2).
     */
    private function ksaQuery(PhenomenonFilter $filter): Builder
    {
        $query = KsaMonthly::query();
        $filter->applyToKsaQuery($query);

        return $query;
    }

    /**
     * Metadata sumber data KSA pada filter aktif (P0-1).
     *
     * @return array{source: string|null, release_status: string|null, data_version: string|null, is_simulated: bool}
     */
    private function ksaMeta(PhenomenonFilter $filter): array
    {
        $rows = $this->ksaQuery($filter)->get(['source', 'release_status', 'data_version']);
        $sources = $rows->pluck('source')->filter()->unique()->values()->all();
        $statuses = $rows->pluck('release_status')->filter()->unique()->values()->all();
        $versions = $rows->pluck('data_version')->filter()->unique()->values()->all();

        $isSimulated = $this->ksaQuery($filter)
            ->where(static function (Builder $query): void {
                $query->where('source', 'seeder_simulasi')
                    ->orWhere('release_status', 'simulasi');
            })
            ->exists();

        return [
            'source' => count($sources) === 1 ? $sources[0] : (count($sources) > 1 ? 'campuran' : null),
            'release_status' => count($statuses) === 1 ? $statuses[0] : (count($statuses) > 1 ? 'campuran' : null),
            'data_version' => count($versions) === 1 ? $versions[0] : (count($versions) > 1 ? 'campuran' : null),
            'is_simulated' => $isSimulated,
        ];
    }

    /**
     * Agregat KSA bulanan per kecamatan sesuai filter bersama.
     *
     * @return Collection<int|string, array{harvest: float, puso: float, production: float}>
     */
    private function ksaByDistrict(PhenomenonFilter $filter): Collection
    {
        return $this->ksaQuery($filter)->get()->groupBy('district_id')->map(fn (Collection $rows): array => [
            'harvest' => round((float) $rows->sum('harvest_area_ha'), 2),
            'puso' => round((float) $rows->sum('puso_area_ha'), 2),
            'production' => round((float) $rows->sum('estimated_production_ton'), 2),
        ]);
    }

    /** @return Collection<int, Report> */
    private function periodReports(PhenomenonFilter $filter): Collection
    {
        $query = Report::with([
            'district',
            'village',
            'sls',
            'pestDetail.opt',
            'irrigationDetail',
            'fertilizerDetail',
            'harvestDetail',
            'weatherDetail',
            'equipmentDetail',
            'verifiedByUser:id,name',
        ]);
        $filter->applyToReportQuery($query);

        return $query->orderBy('report_date')->get();
    }

    /**
     * Data pembanding (periode sebelumnya & tahun lalu) untuk narasi komparatif (P2-2).
     *
     * @return array{previous_matrix: Collection<int|string, array<string, mixed>>, year_ago_matrix: Collection<int|string, array<string, mixed>>, previous_regency: array<string, mixed>, year_ago_regency: array<string, mixed>, previous_label: string, year_ago_label: string}
     */
    private function comparisonMatrices(PhenomenonFilter $filter, ?Collection $districts = null): array
    {
        $year = $filter->year;
        if ($filter->subround !== null && $filter->subround >= 1 && $filter->subround <= 3) {
            $previousFilter = $filter->withPeriod(
                $filter->subround > 1 ? $year : $year - 1,
                null,
                $filter->subround > 1 ? $filter->subround - 1 : 3,
                null
            );
        } elseif ($filter->quarter !== null && $filter->quarter >= 1 && $filter->quarter <= 4) {
            $previousFilter = $filter->withPeriod(
                $filter->quarter > 1 ? $year : $year - 1,
                null,
                null,
                $filter->quarter > 1 ? $filter->quarter - 1 : 4
            );
        } elseif ($filter->month !== null && $filter->month >= 1 && $filter->month <= 12) {
            $previousFilter = $filter->withPeriod(
                $filter->month > 1 ? $year : $year - 1,
                $filter->month > 1 ? $filter->month - 1 : 12,
                null,
                null
            );
        } else {
            $previousFilter = $filter->withPeriod($year - 1, null, null, null);
        }
        $yearAgoFilter = $filter->withPeriod($year - 1, $filter->month, $filter->subround, $filter->quarter);

        // withComparison:false — hindari rekursi tak hingga saat membangun matriks pembanding.
        $previousMatrix = collect($this->buildMatrix(
            $previousFilter,
            $this->periodReports($previousFilter),
            $previousFilter->periodLabel(),
            false,
            $districts
        ))->keyBy('district_id');
        $yearAgoMatrix = collect($this->buildMatrix(
            $yearAgoFilter,
            $this->periodReports($yearAgoFilter),
            $yearAgoFilter->periodLabel(),
            false,
            $districts
        ))->keyBy('district_id');

        $regencyFromMatrix = static fn (Collection $matrix): array => [
            'total_reports' => array_sum(array_column($matrix->all(), 'total_reports')),
            'harvest_area_ha' => round(array_sum(array_column($matrix->all(), 'harvest_area_ha')), 2),
            'affected_pest_ha' => round(array_sum(array_column($matrix->all(), 'affected_pest_ha')), 2),
            'impacted_weather_ha' => round(array_sum(array_column($matrix->all(), 'impacted_weather_ha')), 2),
        ];

        return [
            'previous_matrix' => $previousMatrix,
            'year_ago_matrix' => $yearAgoMatrix,
            'previous_regency' => $regencyFromMatrix($previousMatrix),
            'year_ago_regency' => $regencyFromMatrix($yearAgoMatrix),
            'previous_label' => $previousFilter->periodLabel(),
            'year_ago_label' => $yearAgoFilter->periodLabel(),
        ];
    }

    /**
     * matriks rekap per kecamatan (dipakai summary & ekspor agregat).
     *
     * @param  Collection<int, Report>  $reports
     * @return list<array<string, mixed>>
     */
    private function buildMatrix(
        PhenomenonFilter $filter,
        Collection $reports,
        string $periodLabel,
        bool $withComparison = true,
        ?Collection $districts = null,
        ?Collection $anomaliesByDistrict = null,
        ?array $comparison = null,
    ): array {
        $districts ??= District::orderBy('code')->get();
        $byDistrict = $reports->groupBy('district_id');
        $ksaByDistrict = $this->ksaByDistrict($filter);
        $matrix = [];
        foreach ($districts as $district) {
            $row = $this->matrixRow($district, $byDistrict->get($district->id, collect()), $periodLabel);
            $ksa = $ksaByDistrict->get($district->id, ['harvest' => 0.0, 'puso' => 0.0, 'production' => 0.0]);
            $row['ksa_harvest_ha'] = $ksa['harvest'];
            $row['ksa_puso_ha'] = $ksa['puso'];
            $row['ksa_production_ton'] = $ksa['production'];
            $matrix[] = $row;
        }

        if ($withComparison) {
            $anomaliesByDistrict ??= collect(
                $this->crossCheckService->check($districts, $reports, $ksaByDistrict)['anomalies']
            )->groupBy('district_id');
            $matrix = $this->enrichMatrixWithNarratives(
                $matrix,
                $periodLabel,
                $comparison ?? $this->comparisonMatrices($filter, $districts),
                $anomaliesByDistrict
            );
        }

        return $matrix;
    }

    /**
     * Perkaya matriks dengan narasi komparatif (q-to-q, y-on-y, anomali) — FIX-7.
     *
     * @param  list<array<string, mixed>>  $matrix
     * @param  Collection<int|string, mixed>  $anomaliesByDistrict
     * @return list<array<string, mixed>>
     */
    private function enrichMatrixWithNarratives(array $matrix, string $periodLabel, array $comparison, Collection $anomaliesByDistrict): array
    {
        foreach ($matrix as &$row) {
            $row['narrative'] = $this->narrativeService->generate(
                $row,
                $periodLabel,
                $comparison['previous_matrix']->get($row['district_id']),
                $comparison['year_ago_matrix']->get($row['district_id']),
                $anomaliesByDistrict->get($row['district_id'], collect())->all(),
                false,
                $comparison['previous_label'],
                $comparison['year_ago_label']
            );
        }

        return $matrix;
    }

    /** @param Collection<int, Report> $reports */
    private function matrixRow(District $district, Collection $reports, string $periodLabel): array
    {
        $pests = $reports->where('report_type', 'pest');
        $weather = $reports->where('report_type', 'weather');
        $harvest = $reports->where('report_type', 'harvest');
        $harvestMetrics = $this->weightedHarvestMetrics($harvest);
        $areas = $this->areaDeduplicator->areas($reports);

        $row = [
            'district_id' => $district->id,
            'district_code' => $district->code,
            'district_name' => $district->name,
            'total_reports' => $reports->count(),
            'verified_reports' => $reports->whereIn('status', Report::AGGREGATABLE_STATUSES)->count(),
            'pest_count' => $pests->count(),
            'irrigation_count' => $reports->where('report_type', 'irrigation')->count(),
            'fertilizer_count' => $reports->where('report_type', 'fertilizer')->count(),
            'harvest_count' => $harvest->count(),
            'weather_count' => $weather->count(),
            'equipment_count' => $reports->where('report_type', 'equipment')->count(),
            'affected_pest_ha' => $areas['pest'],
            'impacted_weather_ha' => $areas['weather'],
            'harvest_area_ha' => $areas['harvest'],
            'raw_sum_ha' => $areas['raw_sum'],
            'dedup_ha' => $areas['dedup'],
            'avg_productivity_ton_ha' => $harvestMetrics['productivity_ton_ha'],
            'avg_productivity_ku_ha_gkg' => $harvestMetrics['productivity_ku_ha_gkg'],
            'avg_farmer_price_rp' => $harvestMetrics['farmer_price_rp'],
            'above_etl_count' => $pests->filter(fn (Report $r) => (bool) $this->pestDetail($r)?->is_above_etl)->count(),
        ];
        $row['narrative'] = $this->narrativeService->generate($row, $periodLabel, null, null, []);

        return $row;
    }

    /**
     * Harga produsen gabah per kualitas, tertimbang volume, dibanding HPP (P2-4).
     *
     * @param  Collection<int, Report>  $reports
     * @return array{hpp_gabah_gkp: float, hpp_gabah_gkg: float, per_kualitas: list<array<string, mixed>>}
     */
    private function producerPrices(Collection $reports): array
    {
        $hppGkp = (float) config('bps.hpp.gabah_gkp');
        $hppGkg = (float) config('bps.hpp.gabah_gkg');
        /** @var list<array<string, mixed>> $perKualitas */
        $perKualitas = [];

        foreach (['GKP', 'GKG', 'lainnya'] as $quality) {
            $weighted = 0.0;
            $volumeKg = 0.0;
            foreach ($reports->where('report_type', 'harvest') as $report) {
                $detail = $this->harvestDetail($report);
                if ($detail === null || $detail->farmer_price_per_kg === null) {
                    continue;
                }
                $kualitas = $detail->price_quality ?? $detail->yield_type;
                if (! is_string($kualitas) || strtolower($kualitas) !== strtolower($quality)) {
                    continue;
                }
                $volume = (float) $detail->harvest_volume;
                $factor = match ($detail->volume_unit) {
                    'kg' => 1.0,
                    'kuintal' => 100.0,
                    default => 1000.0,
                };
                $volumeKg += $volume * $factor;
                $weighted += (float) $detail->farmer_price_per_kg * $volume * $factor;
            }

            $hpp = $quality === 'GKG' ? $hppGkg : $hppGkp;
            $harga = $volumeKg > 0 ? round($weighted / $volumeKg, 2) : null;
            $perKualitas[] = [
                'kualitas' => $quality,
                'harga_rata_tertimbang' => $harga,
                'volume_kg' => round($volumeKg, 2),
                'hpp' => $hpp,
                'selisih' => $harga !== null ? round($harga - $hpp, 2) : null,
                'selisih_persen' => $harga !== null && $hpp > 0 ? round(($harga - $hpp) / $hpp * 100, 2) : null,
            ];
        }

        return [
            'hpp_gabah_gkp' => $hppGkp,
            'hpp_gabah_gkg' => $hppGkg,
            'per_kualitas' => $perKualitas,
        ];
    }

    /**
     * Rata-rata tertimbang dari data mikro panen (P0-4).
     *
     * Produktivitas = total produksi / total luas panen (tertimbang luas).
     * Harga petani = rata-rata harga tertimbang volume panen (kg).
     * Angka kabupaten dihitung dari seluruh data mikro, bukan rata-rata
     * dari rata-rata kecamatan.
     *
     * @param  Collection<int, Report>  $harvestReports
     * @return array{productivity_ton_ha: float|null, productivity_ku_ha_gkg: float|null, farmer_price_rp: float|null, production_ton: float, harvest_area_ha: float}
     */
    private function weightedHarvestMetrics(Collection $harvestReports): array
    {
        $productionTon = 0.0;
        $areaHa = 0.0;
        $weightedPrice = 0.0;
        $priceVolumeKg = 0.0;
        $weightedKuHa = 0.0;
        $kuAreaHa = 0.0;

        foreach ($harvestReports as $report) {
            $detail = $this->harvestDetail($report);
            if ($detail === null) {
                continue;
            }

            $volume = (float) $detail->harvest_volume;
            $area = (float) $detail->harvest_area_ha;
            $tonFactor = match ($detail->volume_unit) {
                'kg' => 0.001,
                'kuintal' => 0.1,
                default => 1.0,
            };
            $kgFactor = match ($detail->volume_unit) {
                'kg' => 1.0,
                'kuintal' => 100.0,
                default => 1000.0,
            };

            $volumeTon = $volume * $tonFactor;
            $volumeKg = $volume * $kgFactor;

            // FIX-3: estimasi produksi dari ubinan murni (volume kosong, luas ada).
            $kuHa = $detail->productivity_ku_ha_gkg !== null
                ? (float) $detail->productivity_ku_ha_gkg
                : null;
            if ($volumeTon <= 0 && $kuHa !== null && $area > 0) {
                $volumeTon = ($kuHa / 10.0) * $area;
                $volumeKg = $volumeTon * 1000.0;
            }

            $productionTon += $volumeTon;
            $areaHa += $area;

            if ($detail->farmer_price_per_kg !== null && $volumeKg > 0) {
                $weightedPrice += (float) $detail->farmer_price_per_kg * $volumeKg;
                $priceVolumeKg += $volumeKg;
            }
            if ($kuHa !== null) {
                // Bobot luas panen; bila ubinan tanpa luas, bobot 1 per plot agar tidak hilang.
                $bobot = $area > 0 ? $area : 1.0;
                $weightedKuHa += $kuHa * $bobot;
                $kuAreaHa += $bobot;
            }
        }

        return [
            'productivity_ton_ha' => $areaHa > 0 ? round($productionTon / $areaHa, 2) : null,
            'productivity_ku_ha_gkg' => $kuAreaHa > 0 ? round($weightedKuHa / $kuAreaHa, 2) : null,
            'farmer_price_rp' => $priceVolumeKg > 0 ? round($weightedPrice / $priceVolumeKg, 2) : null,
            'production_ton' => round($productionTon, 2),
            'harvest_area_ha' => round($areaHa, 2),
        ];
    }

    private function detailSummary(Report $report): string
    {
        return match ($report->report_type) {
            'pest' => 'OPT: '.$this->optName($report).' ('.$this->pestDetail($report)?->intensity_level.')',
            'irrigation' => 'Saluran '.$this->irrigationDetail($report)?->channel_type,
            'fertilizer' => $this->fertilizerDetail($report)?->fertilizer_type.' '.$this->fertilizerDetail($report)?->dosage_amount.' '.$this->fertilizerDetail($report)?->dosage_unit,
            'harvest' => $this->harvestDetail($report)?->commodity.' '.$this->harvestDetail($report)?->harvest_volume.' '.$this->harvestDetail($report)?->volume_unit,
            'weather' => $this->weatherDetail($report)?->weather_condition,
            'equipment' => $this->equipmentDetail($report)?->equipment_name,
            default => '',
        };
    }

    private function optName(Report $report): string
    {
        $detail = $this->pestDetail($report);
        if ($detail === null) {
            return '—';
        }
        $opt = $detail->getRelationValue('opt');

        return $opt instanceof Opt ? (string) $opt->name : '—';
    }

    /** Nama verifikator untuk ekspor mikro (J-4). */
    private function verifierName(Report $report): string
    {
        $verifier = $report->getRelationValue('verifiedByUser');

        return $verifier instanceof User ? (string) $verifier->name : '';
    }

    /** @return array{0: string, 1: string, 2: string} Luas OPT, cuaca, dan panen per jenis. */
    private function areaColumns(Report $report): array
    {
        $pest = $this->pestDetail($report)?->affected_area_ha;
        $weather = $this->weatherDetail($report)?->impacted_area_ha;
        $harvest = $this->harvestDetail($report)?->harvest_area_ha;

        return [
            $pest !== null ? (string) round((float) $pest, 2) : '',
            $weather !== null ? (string) round((float) $weather, 2) : '',
            $harvest !== null ? (string) round((float) $harvest, 2) : '',
        ];
    }

    private function roman(int $number): string
    {
        return [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV'][$number] ?? (string) $number;
    }

    private function districtCode(Report $report): string
    {
        $district = $this->district($report);

        return $district === null ? '' : (string) $district->code;
    }

    private function districtName(Report $report): string
    {
        $district = $this->district($report);

        return $district === null ? '' : (string) $district->name;
    }

    private function villageCode(Report $report): string
    {
        $village = $this->village($report);

        return $village === null ? '' : (string) $village->code;
    }

    private function villageName(Report $report): string
    {
        $village = $this->village($report);

        return $village === null ? '' : (string) $village->name;
    }

    private function slsId(Report $report): string
    {
        $sls = $this->sls($report);

        return $sls === null ? '' : (string) $sls->idsls;
    }

    private function district(Report $report): ?District
    {
        $value = $report->getRelationValue('district');

        return $value instanceof District ? $value : null;
    }

    private function village(Report $report): ?Village
    {
        $value = $report->getRelationValue('village');

        return $value instanceof Village ? $value : null;
    }

    private function sls(Report $report): ?Sls
    {
        $value = $report->getRelationValue('sls');

        return $value instanceof Sls ? $value : null;
    }

    private function pestDetail(Report $report): ?ReportPestDetail
    {
        $value = $report->getRelationValue('pestDetail');

        return $value instanceof ReportPestDetail ? $value : null;
    }

    private function harvestDetail(Report $report): ?ReportHarvestDetail
    {
        $value = $report->getRelationValue('harvestDetail');

        return $value instanceof ReportHarvestDetail ? $value : null;
    }

    private function weatherDetail(Report $report): ?ReportWeatherDetail
    {
        $value = $report->getRelationValue('weatherDetail');

        return $value instanceof ReportWeatherDetail ? $value : null;
    }

    private function irrigationDetail(Report $report): ?ReportIrrigationDetail
    {
        $value = $report->getRelationValue('irrigationDetail');

        return $value instanceof ReportIrrigationDetail ? $value : null;
    }

    private function fertilizerDetail(Report $report): ?ReportFertilizerDetail
    {
        $value = $report->getRelationValue('fertilizerDetail');

        return $value instanceof ReportFertilizerDetail ? $value : null;
    }

    private function equipmentDetail(Report $report): ?ReportEquipmentDetail
    {
        $value = $report->getRelationValue('equipmentDetail');

        return $value instanceof ReportEquipmentDetail ? $value : null;
    }
}
