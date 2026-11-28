<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\ReportPestDetail;
use App\Models\ReportWeatherDetail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Deduplikasi luas terdampak/panen (P1-4).
 *
 * Pengelompokan: (sls_id atau village_id bila SLS kosong, report_type,
 * commodity, bulan). Nilai maksimum per kelompok dijumlahkan (strategi
 * `max`), atau dijumlahkan seluruhnya (strategi `sum`) sesuai
 * `config('bps.dedup.strategy')`.
 *
 * Catatan: tindak lanjut Gerdal (`report_pest_followups`) TIDAK menambah luas
 * karena agregasi hanya membaca tabel `reports`.
 */
final class AreaDeduplicator
{
    /**
     * @param  Collection<int, Report>  $reports
     * @return array{pest: float, weather: float, harvest: float, raw_sum: float, dedup: float}
     */
    public function areas(Collection $reports): array
    {
        /** @var array<string, float> $groups */
        $groups = [];
        /** @var array<string, float> $rawByType */
        $rawByType = ['pest' => 0.0, 'weather' => 0.0, 'harvest' => 0.0];
        $strategy = (string) config('bps.dedup.strategy', 'max');

        foreach ($reports as $report) {
            $area = $this->reportArea($report);
            if ($area <= 0) {
                continue;
            }
            $type = (string) $report->report_type;
            if (! array_key_exists($type, $rawByType)) {
                continue;
            }
            $rawByType[$type] += $area;

            $unit = $report->sls_id
                ? 'sls:'.$report->sls_id
                : ($report->village_id
                    ? 'village:'.$report->village_id
                    : 'district:'.$report->district_id);
            $refDate = $report->event_date ?? $report->report_date;
            $month = $refDate
                ? Carbon::parse((string) $refDate)->format('Y-m')
                : 'unknown';
            $key = $unit.'|'.$type.'|'.($report->commodity ?? '').'|'.$month;

            if (! array_key_exists($key, $groups)) {
                $groups[$key] = $area;
            } elseif ($strategy === 'sum') {
                $groups[$key] += $area;
            } else {
                $groups[$key] = max($groups[$key], $area);
            }
        }

        /** @var array<string, float> $dedupByType */
        $dedupByType = ['pest' => 0.0, 'weather' => 0.0, 'harvest' => 0.0];
        foreach ($groups as $key => $area) {
            $parts = explode('|', $key);
            $type = $parts[1] ?? '';
            if (array_key_exists($type, $dedupByType)) {
                $dedupByType[$type] += $area;
            }
        }

        return [
            'pest' => round($dedupByType['pest'], 2),
            'weather' => round($dedupByType['weather'], 2),
            'harvest' => round($dedupByType['harvest'], 2),
            'raw_sum' => round(array_sum($rawByType), 2),
            'dedup' => round(array_sum($dedupByType), 2),
        ];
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
