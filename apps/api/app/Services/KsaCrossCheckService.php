<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\ReportPestDetail;
use App\Models\ReportWeatherDetail;
use Illuminate\Support\Collection;

/**
 * Validasi silang dua arah dan berbasis besaran antara KSA dan laporan lapangan (P1-3).
 *
 * Menghasilkan anomali per kecamatan dengan tipe:
 * - under_reporting: puso KSA tinggi tetapi laporan lapangan sedikit/tiada.
 * - over_reporting: luas lapangan melebihi LBS, atau ada laporan Puso/Berat sementara puso KSA = 0.
 * - harvest_deviation: deviasi luas panen laporan terhadap KSA melebihi ambang.
 */
final class KsaCrossCheckService
{
    /**
     * @param  Collection<int, District>  $districts
     * @param  Collection<int, Report>  $reports
     * @param  Collection<int|string, array{harvest: float, puso: float, production: float}>  $ksaByDistrict
     * @return array{anomalies: list<array<string, mixed>>, notes: list<string>}
     */
    public function check(Collection $districts, Collection $reports, Collection $ksaByDistrict): array
    {
        /** @var list<array<string, mixed>> $anomalies */
        $anomalies = [];
        /** @var list<string> $notes */
        $notes = [];
        $byDistrict = $reports->groupBy('district_id');

        $minPuso = (float) config('bps.crosscheck.min_puso_ha');
        $underRatio = (float) config('bps.crosscheck.under_reporting_ratio_pct');
        $overLbs = (float) config('bps.crosscheck.over_reporting_lbs_pct');
        $harvestDeviation = (float) config('bps.crosscheck.harvest_deviation_pct');

        foreach ($districts as $district) {
            $ksa = $ksaByDistrict->get($district->id, ['harvest' => 0.0, 'puso' => 0.0, 'production' => 0.0]);
            $pusoKsa = (float) $ksa['puso'];
            $harvestKsa = (float) $ksa['harvest'];
            $districtReports = $byDistrict->get($district->id, collect());
            $verified = $districtReports->filter(
                static fn (Report $report): bool => $report->status === 'Diverifikasi'
            );

            $fieldAffected = 0.0;
            $reportHarvest = 0.0;
            $pusoIntensity = 0;
            $relevantCount = 0;
            foreach ($verified as $report) {
                if (! in_array($report->report_type, ['pest', 'weather', 'harvest'], true)) {
                    continue;
                }
                $relevantCount++;
                if ($report->report_type === 'pest') {
                    $detail = $report->getRelationValue('pestDetail');
                    if ($detail instanceof ReportPestDetail) {
                        $fieldAffected += (float) $detail->affected_area_ha;
                        if (in_array((string) $detail->intensity_level, ['Puso', 'Berat'], true)) {
                            $pusoIntensity++;
                        }
                    }
                } elseif ($report->report_type === 'weather') {
                    $detail = $report->getRelationValue('weatherDetail');
                    if ($detail instanceof ReportWeatherDetail) {
                        $fieldAffected += (float) $detail->impacted_area_ha;
                    }
                } elseif ($report->report_type === 'harvest') {
                    $detail = $report->getRelationValue('harvestDetail');
                    if ($detail instanceof ReportHarvestDetail) {
                        $reportHarvest += (float) $detail->harvest_area_ha;
                    }
                }
            }

            $base = [
                'district_id' => $district->id,
                'district_code' => (string) $district->code,
                'district_name' => (string) $district->name,
            ];

            // 1. Under-reporting
            if ($pusoKsa > $minPuso) {
                if ($relevantCount === 0) {
                    $anomalies[] = $base + [
                        'type' => 'under_reporting',
                        'severity' => 'tinggi',
                        'ksa_value' => round($pusoKsa, 2),
                        'field_value' => 0.0,
                        'threshold' => round($pusoKsa * $underRatio / 100, 2),
                        'explanation' => 'Puso KSA '.number_format($pusoKsa, 2, ',', '.')
                            .' Ha melebihi ambang, tetapi tidak ada laporan lapangan terverifikasi yang relevan.',
                    ];
                } elseif ($fieldAffected < $pusoKsa * $underRatio / 100) {
                    $anomalies[] = $base + [
                        'type' => 'under_reporting',
                        'severity' => 'sedang',
                        'ksa_value' => round($pusoKsa, 2),
                        'field_value' => round($fieldAffected, 2),
                        'threshold' => round($pusoKsa * $underRatio / 100, 2),
                        'explanation' => 'Luas terdampak laporan ('.number_format($fieldAffected, 2, ',', '.')
                            .' Ha) kurang dari '.$underRatio.'% puso KSA ('.number_format($pusoKsa, 2, ',', '.').' Ha).',
                    ];
                }
            }

            // 2. Over-reporting (berbasis LBS & berbasis intensitas)
            $lbs = $district->lbs_ha !== null ? (float) $district->lbs_ha : null;
            if ($lbs === null || $lbs <= 0) {
                $notes[] = 'LBS kecamatan '.$district->code.' belum tersedia; aturan berbasis LBS dilewati.';
            } elseif ($fieldAffected > $lbs * $overLbs / 100) {
                $anomalies[] = $base + [
                    'type' => 'over_reporting',
                    'severity' => 'tinggi',
                    'ksa_value' => round($lbs, 2),
                    'field_value' => round($fieldAffected, 2),
                    'threshold' => round($lbs * $overLbs / 100, 2),
                    'explanation' => 'Luas terdampak laporan ('.number_format($fieldAffected, 2, ',', '.')
                        .' Ha) melebihi '.$overLbs.'% Luas Baku Sawah ('.number_format($lbs, 2, ',', '.').' Ha).',
                ];
            }
            if ($pusoIntensity > 0 && $pusoKsa <= 0) {
                $anomalies[] = $base + [
                    'type' => 'over_reporting',
                    'severity' => 'tinggi',
                    'ksa_value' => 0.0,
                    'field_value' => (float) $pusoIntensity,
                    'threshold' => 1.0,
                    'explanation' => 'Ada '.$pusoIntensity.' laporan berintensitas Puso/Berat, tetapi puso KSA = 0.',
                ];
            }

            // 3. Deviasi luas panen
            if ($harvestKsa > 0 && $reportHarvest > 0) {
                $deviation = abs($reportHarvest - $harvestKsa) / $harvestKsa * 100;
                if ($deviation > $harvestDeviation) {
                    $anomalies[] = $base + [
                        'type' => 'harvest_deviation',
                        'severity' => $deviation > $harvestDeviation * 2 ? 'tinggi' : 'sedang',
                        'ksa_value' => round($harvestKsa, 2),
                        'field_value' => round($reportHarvest, 2),
                        'threshold' => round($harvestDeviation, 2),
                        'explanation' => 'Deviasi luas panen laporan terhadap KSA '.number_format($deviation, 2, ',', '.')
                            .'% melebihi ambang '.$harvestDeviation.'%.',
                    ];
                }
            }
        }

        return ['anomalies' => $anomalies, 'notes' => $notes];
    }
}
