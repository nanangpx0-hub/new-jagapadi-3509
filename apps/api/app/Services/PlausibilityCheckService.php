<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BpsRegionalStat;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\ReportPestDetail;
use App\Models\ReportWeatherDetail;
use App\Models\Sls;
use App\Models\UbinanSample;

/**
 * Pemeriksaan kewajaran otomatis saat submit (P1-6).
 * TIDAK memblokir pengiriman — hanya menghasilkan flag untuk antrean verifikasi.
 */
final class PlausibilityCheckService
{
    public function __construct(private readonly WeatherComparisonService $weatherComparison) {}

    /**
     * @return list<array{kode: string, pesan: string, nilai: float, batas: string}>
     */
    public function check(Report $report): array
    {
        /** @var list<array{kode: string, pesan: string, nilai: float, batas: string}> $flags */
        $flags = [];
        $commodity = strtolower(trim((string) ($report->commodity ?? '')));
        if ($commodity === '') {
            $detailCommodity = $report->getRelationValue('harvestDetail');
            if ($detailCommodity instanceof ReportHarvestDetail) {
                $commodity = strtolower(trim((string) $detailCommodity->commodity));
            }
        }

        $harvestDetail = $report->getRelationValue('harvestDetail');
        if ($harvestDetail instanceof ReportHarvestDetail) {
            $flags = array_merge($flags, $this->checkProductivity($commodity, $harvestDetail));
            $flags = array_merge($flags, $this->checkBpsProvitasCrossCheck($report, $commodity, $harvestDetail));
            $flags = array_merge($flags, $this->checkPrice($commodity, $harvestDetail));
        }

        if ($report->report_type === 'weather' && $report->getRelationValue('weatherDetail') instanceof ReportWeatherDetail) {
            $flags = array_merge($flags, $this->weatherComparison->flags($report));
        }

        $area = $this->reportArea($report);
        if ($area > 0) {
            $flags = array_merge($flags, $this->checkArea($report, $area));
        }

        return $flags;
    }

    /** @return list<array{kode: string, pesan: string, nilai: float, batas: string}> */
    private function checkProductivity(string $commodity, ReportHarvestDetail $detail): array
    {
        // FIX-3: batas kewajaran dinyatakan dalam ton/ha GKG, sehingga hasil
        // Ubinan (ku/ha GKG) lebih relevan daripada productivity_ton_ha campuran.
        $dariUbinan = $detail->productivity_ku_ha_gkg !== null;
        $value = $dariUbinan
            ? (float) $detail->productivity_ku_ha_gkg / 10.0
            : $detail->productivity_ton_ha;
        if ($value === null) {
            return [];
        }
        /** @var array{0: float, 1: float}|null $range */
        $range = config('bps.plausibility.productivity.'.$commodity);
        if (! is_array($range)) {
            return [];
        }

        $min = (float) $range[0];
        $max = (float) $range[1];
        if ((float) $value >= $min && (float) $value <= $max) {
            return [];
        }

        return [[
            'kode' => 'produktivitas_di_luar_kewajaran',
            'pesan' => 'Produktivitas '.$commodity.' '.number_format((float) $value, 2, ',', '.')
                .' ton/ha'.($dariUbinan ? ' GKG (hasil Ubinan)' : '')
                .' di luar rentang wajar '.number_format($min, 2, ',', '.').'–'.number_format($max, 2, ',', '.').' ton/ha.',
            'nilai' => round((float) $value, 2),
            'batas' => $min.'–'.$max,
        ]];
    }

    /**
     * P1-2: Validasi silang produktivitas laporan lapangan (ku/ha GKG) terhadap
     * median ubinan BPS kecamatan dan provitas kabupaten Jember (S5).
     * Konversi GKP->GKG padi memakai faktor 0,8602 dari sheet Konversi Evaluasi Provitas BPS Jatim.
     *
     * @return list<array{kode: string, pesan: string, nilai: float, batas: string}>
     */
    private function checkBpsProvitasCrossCheck(Report $report, string $commodity, ReportHarvestDetail $detail): array
    {
        if ($detail->productivity_ku_ha_gkg === null) {
            return [];
        }
        $reportedGkg = (float) $detail->productivity_ku_ha_gkg;
        if ($reportedGkg <= 0) {
            return [];
        }

        $date = $report->report_date ?? $report->created_at ?? now();
        $month = (int) $date->month;
        $year = (int) $date->year;
        $subround = $month <= 4 ? 1 : ($month <= 8 ? 2 : 3);
        $isPadi = $commodity === 'padi' || str_starts_with($commodity, 'padi_');
        // Faktor GKP->GKG padi dari sheet Konversi (Evaluasi Provitas BPS Jatim: 0,8602).
        $factor = $isPadi ? (float) config('bps.data_strategis.gkp_to_gkg_bps', 0.8602) : 1.0;
        $thresholdPct = (float) config('bps.plausibility.bps_provitas_deviation_pct', 25.0);

        $targetCommodities = match ($commodity) {
            'padi', 'padi_sawah' => ['padi_sawah', 'padi'],
            default => [$commodity],
        };

        // 1. Cari median ubinan BPS kecamatan + subround yang sama (hanya final, tahun <= tahun laporan)
        $refGkg = null;
        $refLabel = '';
        if ($report->district_id > 0) {
            $ubinanVals = UbinanSample::query()
                ->where('district_id', $report->district_id)
                ->where('subround', $subround)
                ->where('tahun', '<=', $year)
                ->whereIn('komoditas_kode', $targetCommodities)
                ->where('is_final', true)
                ->whereNotNull('provitas_ku_ha')
                ->pluck('provitas_ku_ha')
                ->map(static fn ($v): float => (float) $v)
                ->sort()
                ->values()
                ->all();

            $n = count($ubinanVals);
            if ($n > 0) {
                $mid = intdiv($n, 2);
                $medianGkp = $n % 2 === 1 ? $ubinanVals[$mid] : ($ubinanVals[$mid - 1] + $ubinanVals[$mid]) / 2.0;
                $refGkg = $medianGkp * $factor;
                $refLabel = 'median ubinan BPS kecamatan (SR'.$subround.')';
            }
        }

        // 2. Fallback: provitas kabupaten Jember (3509) dari Evaluasi Provitas BPS (S5)
        if ($refGkg === null) {
            $stat = BpsRegionalStat::query()
                ->where('wilayah_kode', '3509')
                ->where('indikator', 'provitas_ku_ha')
                ->whereIn('komoditas', $targetCommodities)
                ->where('periode_jenis', 'subround')
                ->where('periode', $subround)
                ->where('tahun', '<=', $year)
                ->orderByDesc('tahun')
                ->first(['nilai', 'tahun']);

            if ($stat !== null && (float) $stat->nilai > 0) {
                $refGkg = (float) $stat->nilai * $factor;
                $refLabel = 'provitas BPS Kab. Jember (SR'.$subround.' '.$stat->tahun.')';
            }
        }

        if ($refGkg === null || $refGkg <= 0) {
            return [];
        }

        $devPct = abs($reportedGkg - $refGkg) / $refGkg * 100.0;
        if ($devPct <= $thresholdPct) {
            return [];
        }

        return [[
            'kode' => 'deviasi_provitas_bps',
            'pesan' => sprintf(
                'Provitas laporan %s ku/ha GKG menyimpang %.1f%% dari %s (%s ku/ha GKG; batas ±%.0f%%).',
                number_format($reportedGkg, 2, ',', '.'),
                $devPct,
                $refLabel,
                number_format($refGkg, 2, ',', '.'),
                $thresholdPct
            ),
            'nilai' => round($reportedGkg, 2),
            'batas' => round($refGkg * (1 - $thresholdPct / 100.0), 2).'–'.round($refGkg * (1 + $thresholdPct / 100.0), 2),
        ]];
    }

    /** @return list<array{kode: string, pesan: string, nilai: float, batas: string}> */
    private function checkPrice(string $commodity, ReportHarvestDetail $detail): array
    {
        $value = $detail->farmer_price_per_kg;
        if ($value === null || $commodity !== 'padi') {
            return [];
        }

        $hpp = $detail->yield_type === 'GKG'
            ? (float) config('bps.hpp.gabah_gkg')
            : (float) config('bps.hpp.gabah_gkp');
        $margin = (float) config('bps.plausibility.price_hpp_margin_pct') / 100.0;
        $lower = $hpp * (1 - $margin);
        $upper = $hpp * (1 + $margin);
        if ((float) $value >= $lower && (float) $value <= $upper) {
            return [];
        }

        return [[
            'kode' => 'harga_di_luar_hpp',
            'pesan' => 'Harga petani Rp'.number_format((float) $value, 0, ',', '.')
                .'/kg di luar rentang HPP ±'.number_format($margin * 100, 0, ',', '.').'% (Rp'
                .number_format($lower, 0, ',', '.').'–Rp'.number_format($upper, 0, ',', '.').'/kg).',
            'nilai' => round((float) $value, 2),
            'batas' => round($lower, 2).'–'.round($upper, 2),
        ]];
    }

    /** @return list<array{kode: string, pesan: string, nilai: float, batas: string}> */
    private function checkArea(Report $report, float $area): array
    {
        if (! $report->sls_id) {
            return [];
        }
        $sls = Sls::find((int) $report->sls_id);
        if ($sls === null || $sls->luas === null) {
            return [];
        }

        $luasHa = (float) $sls->luas * (float) config('bps.plausibility.sls_luas_to_ha');
        $max = $luasHa * (float) config('bps.plausibility.area_vs_sls_pct') / 100.0;
        if ($area <= $max) {
            return [];
        }

        return [[
            'kode' => 'luas_melebihi_sls',
            'pesan' => 'Luas laporan '.number_format($area, 2, ',', '.')
                .' Ha melebihi batas kewajaran luas SLS '.number_format($max, 2, ',', '.').' Ha.',
            'nilai' => round($area, 2),
            'batas' => (string) round($max, 2),
        ]];
    }

    private function reportArea(Report $report): float
    {
        $detail = match ($report->report_type) {
            'pest' => $report->getRelationValue('pestDetail'),
            'weather' => $report->getRelationValue('weatherDetail'),
            'harvest' => $report->getRelationValue('harvestDetail'),
            default => null,
        };

        if ($detail instanceof ReportPestDetail) {
            return (float) $detail->affected_area_ha;
        }
        if ($detail instanceof ReportWeatherDetail) {
            return (float) $detail->impacted_area_ha;
        }
        if ($detail instanceof ReportHarvestDetail) {
            return (float) $detail->harvest_area_ha;
        }

        return 0.0;
    }
}
