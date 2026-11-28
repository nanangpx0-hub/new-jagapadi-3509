<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Report;
use App\Models\ReportHarvestDetail;
use Illuminate\Support\Collection;

/** Harga produsen tertimbang volume (P2-4) — dipakai ulang oleh PDRB (J-8). */
final class ProducerPriceService
{
    /**
     * @param  Collection<int, Report>  $reports
     * @return array{hpp_gabah_gkp: float, hpp_gabah_gkg: float, per_kualitas: list<array<string, mixed>>}
     */
    public function calculate(Collection $reports): array
    {
        $hppGkp = (float) config('bps.hpp.gabah_gkp');
        $hppGkg = (float) config('bps.hpp.gabah_gkg');
        /** @var list<array<string, mixed>> $perKualitas */
        $perKualitas = [];

        foreach (['GKP', 'GKG', 'lainnya'] as $quality) {
            $weighted = 0.0;
            $volumeKg = 0.0;
            foreach ($reports->where('report_type', 'harvest') as $report) {
                $detail = $report->getRelationValue('harvestDetail');
                if (! $detail instanceof ReportHarvestDetail || $detail->farmer_price_per_kg === null) {
                    continue;
                }
                $kualitas = trim((string) ($detail->price_quality ?? $detail->yield_type ?? ''));
                $normalized = in_array(strtoupper($kualitas), ['GKP', 'GKG'], true)
                    ? strtoupper($kualitas)
                    : 'lainnya';
                if (strtolower($normalized) !== strtolower($quality)) {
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

        return ['hpp_gabah_gkp' => $hppGkp, 'hpp_gabah_gkg' => $hppGkg, 'per_kualitas' => $perKualitas];
    }

    /** Harga rata-rata keseluruhan dari hasil calculate(). */
    public function overallPrice(array $prices): ?float
    {
        $totalVolume = 0.0;
        $weighted = 0.0;
        foreach ($prices['per_kualitas'] ?? [] as $item) {
            $volume = (float) ($item['volume_kg'] ?? 0);
            $harga = $item['harga_rata_tertimbang'] ?? null;
            if ($harga === null || $volume <= 0) {
                continue;
            }
            $totalVolume += $volume;
            $weighted += (float) $harga * $volume;
        }

        return $totalVolume > 0 ? round($weighted / $totalVolume, 2) : null;
    }
}
