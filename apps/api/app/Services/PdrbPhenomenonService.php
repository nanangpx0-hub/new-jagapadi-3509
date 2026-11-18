<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\KsaMonthly;
use App\Models\Report;
use App\Models\ReportPestDetail;
use App\Models\ReportWeatherDetail;
use App\Support\AreaDeduplicator;
use Illuminate\Support\Carbon;

/**
 * Template fenomena pendukung PDRB Lapangan Usaha A (P2-1).
 * Rule-based/deterministik — tanpa LLM.
 */
final class PdrbPhenomenonService
{
    public function __construct(private readonly AreaDeduplicator $areaDeduplicator) {}

    /** @var array<string, array{nama: string, komoditas: list<string>}> */
    private const SUBKATEGORI = [
        'tanaman_pangan' => [
            'nama' => 'Tanaman Pangan',
            'komoditas' => ['padi', 'jagung', 'kedelai', 'edamame'],
        ],
        'hortikultura' => [
            'nama' => 'Hortikultura',
            'komoditas' => ['cabai', 'hortikultura'],
        ],
        'perkebunan' => [
            'nama' => 'Perkebunan (tembakau & tebu)',
            'komoditas' => ['tembakau', 'tebu'],
        ],
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function build(int $year, int $quarter, ?int $ownerId = null): array
    {
        $result = [];
        foreach (self::SUBKATEGORI as $code => $definition) {
            $current = $this->metric($year, $quarter, $definition['komoditas'], $ownerId);
            $previous = $this->metric(...$this->previousPeriod($year, $quarter), commodities: $definition['komoditas'], ownerId: $ownerId);
            $yearAgo = $this->metric($year - 1, $quarter, $definition['komoditas'], $ownerId);

            $result[] = [
                'kode' => $code,
                'nama' => $definition['nama'],
                'komoditas' => $definition['komoditas'],
                'indikator_utama' => [
                    'nama' => 'Luas panen (Ha)',
                    'nilai' => $current['luas_panen_ha'],
                    'satuan' => 'Ha',
                    'sumber_nilai' => $current['sumber_nilai'],
                ],
                'perubahan' => [
                    'luas_panen_q_to_q' => $this->change($current['luas_panen_ha'], $previous['luas_panen_ha']),
                    'luas_panen_y_on_y' => $this->change($current['luas_panen_ha'], $yearAgo['luas_panen_ha']),
                    'jumlah_laporan_q_to_q' => $this->change($current['jumlah_laporan'], $previous['jumlah_laporan']),
                    'jumlah_laporan_y_on_y' => $this->change($current['jumlah_laporan'], $yearAgo['jumlah_laporan']),
                ],
                'penyebab' => $current['penyebab'],
                'sumber' => $current['sumber'],
                'luas_terdampak_ha' => $current['luas_terdampak_ha'],
                'ksa_simulasi' => $current['ksa_simulasi'],
            ];
        }

        return $result;
    }

    /** @return array{0: int, 1: int} */
    private function previousPeriod(int $year, int $quarter): array
    {
        if ($quarter > 1) {
            return [$year, $quarter - 1];
        }

        return [$year - 1, 4];
    }

    /**
     * Hitung metrik satu subkategori pada satu triwulan.
     *
     * @param  list<string>  $commodities
     * @return array{luas_panen_ha: float, jumlah_laporan: int, luas_terdampak_ha: float, penyebab: list<string>, sumber: list<string>, sumber_nilai: string, ksa_simulasi: bool}
     */
    private function metric(int $year, int $quarter, array $commodities, ?int $ownerId = null): array
    {
        $startMonth = ($quarter - 1) * 3 + 1;
        $endMonth = $quarter * 3;

        $reports = Report::with(['harvestDetail', 'pestDetail', 'weatherDetail'])
            ->whereIn('status', Report::AGGREGATABLE_STATUSES)
            ->whereYear('report_date', $year)
            ->whereBetween('report_date', [
                sprintf('%04d-%02d-01', $year, $startMonth),
                Carbon::create($year, $endMonth, 1)->endOfMonth()->toDateString(),
            ])
            ->whereIn('commodity', $commodities)
            ->when($ownerId !== null, static fn ($query) => $query->where('user_id', $ownerId))
            ->orderBy('report_date')
            ->get();

        // FIX-8: luas panen/terdampak dihitung dari data yang sudah deduplikasi.
        $areas = $this->areaDeduplicator->areas($reports);
        $harvestArea = $areas['harvest'];
        $affectedArea = round($areas['pest'] + $areas['weather'], 2);
        /** @var list<string> $penyebab */
        $penyebab = [];
        /** @var list<string> $sumber */
        $sumber = [];
        foreach ($reports as $report) {
            if ($report->report_number !== null) {
                $sumber[] = (string) $report->report_number;
            }
            $pest = $report->getRelationValue('pestDetail');
            if ($pest instanceof ReportPestDetail) {
                $penyebab[] = 'Serangan OPT ('.$pest->intensity_level.')';
            }
            $weather = $report->getRelationValue('weatherDetail');
            if ($weather instanceof ReportWeatherDetail) {
                $penyebab[] = 'Cuaca: '.$weather->weather_condition;
            }
            if (is_array($report->statistical_impacts)) {
                foreach ($report->statistical_impacts as $impact) {
                    $penyebab[] = 'Dampak statistik: '.(string) $impact;
                }
            }
        }

        $ksaQuery = KsaMonthly::where('year', $year)
            ->whereBetween('month', [$startMonth, $endMonth])
            ->whereIn('commodity', $commodities);
        $ksaHarvest = round((float) (clone $ksaQuery)->sum('harvest_area_ha'), 2);
        $ksaSimulasi = (clone $ksaQuery)
            ->where(static function ($query): void {
                $query->where('source', 'seeder_simulasi')->orWhere('release_status', 'simulasi');
            })
            ->exists();

        // KSA dipakai bila tersedia (padi/jagung); mode petugas memakai luas panen
        // laporan miliknya sendiri agar tidak menimpa dengan angka KSA kabupaten.
        $modePetugas = $ownerId !== null;
        $sumberNilai = ! $modePetugas && $ksaHarvest > 0 ? 'KSA' : 'laporan';
        $luasPanen = ! $modePetugas && $ksaHarvest > 0 ? $ksaHarvest : round($harvestArea, 2);

        return [
            'luas_panen_ha' => $luasPanen,
            'jumlah_laporan' => $reports->count(),
            'luas_terdampak_ha' => round($affectedArea, 2),
            'penyebab' => array_values(array_unique($penyebab)),
            'sumber' => array_values(array_unique($sumber)),
            'sumber_nilai' => $sumberNilai,
            'ksa_simulasi' => $ksaSimulasi,
        ];
    }

    /** @return array{absolut: float, persen: float|null} */
    private function change(float $current, float $previous): array
    {
        return [
            'absolut' => round($current - $previous, 2),
            'persen' => $previous > 0 ? round(($current - $previous) / $previous * 100, 2) : null,
        ];
    }
}
