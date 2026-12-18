<?php

declare(strict_types=1);

namespace App\Services\Siskaperbapo;

use App\Models\ExtPriceObservation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Penanda pencilan "lonjakan yang kembali" pada deret harga harian.
 *
 * Satu deret = (source, level, kabkota, market, source_item_id). Sekelompok
 * pengamatan berurutan (maks. `max_run`) ditandai pencilan bila:
 *   - semuanya menyimpang > `threshold` dari harga acuan sebelumnya, ke arah yang sama, dan
 *   - pengamatan sesudahnya kembali ke dekat harga acuan (selisih <= `return_tolerance`),
 *   - dengan jarak antarpengamatan tidak lebih dari `max_gap_days`.
 * Lonjakan yang bertahan (tidak kembali) TIDAK ditandai — bisa jadi perubahan harga nyata.
 */
final class PriceOutlierDetector
{
    /**
     * Hitung ulang penanda untuk satu rentang tanggal (diperlebar agar konteks tetangga ikut).
     *
     * @return array{series: int, flagged: int}
     */
    public function recompute(string $source, string $kabkota, ?string $from = null, ?string $to = null): array
    {
        $cfg = (array) config('siskaperbapo.outlier');
        $threshold = (float) ($cfg['threshold'] ?? 0.6);
        $maxRun = max(1, (int) ($cfg['max_run'] ?? 3));
        $maxGap = max(1, (int) ($cfg['max_gap_days'] ?? 7));
        $tolerance = (float) ($cfg['return_tolerance'] ?? 0.3);
        $pad = $maxGap * ($maxRun + 2);

        $query = ExtPriceObservation::query()
            ->where('source', $source)->where('kabkota', $kabkota)
            ->when($from !== null, fn ($q) => $q->where('date', '>=', Carbon::parse($from)->subDays($pad)->toDateString()))
            ->when($to !== null, fn ($q) => $q->where('date', '<=', Carbon::parse($to)->addDays($pad)->toDateString()))
            ->orderBy('level')->orderBy('market')->orderBy('source_item_id')->orderBy('date');

        $series = 0;
        $flagged = 0;
        $groups = $query->get(['id', 'level', 'market', 'source_item_id', 'date', 'price'])
            ->groupBy(fn ($r) => $r->level.'|'.$r->market.'|'.$r->source_item_id);

        DB::transaction(function () use ($groups, $threshold, $maxRun, $maxGap, $tolerance, &$series, &$flagged): void {
            foreach ($groups as $rows) {
                $series++;
                $rows = $rows->values();
                $marks = $this->detect($rows->all(), $threshold, $maxRun, $maxGap, $tolerance);
                $ids = $rows->pluck('id')->all();

                ExtPriceObservation::whereIn('id', $ids)->update(['is_outlier' => false, 'outlier_reason' => null]);
                foreach ($marks as $idx => $reason) {
                    ExtPriceObservation::whereKey($rows[$idx]->id)->update(['is_outlier' => true, 'outlier_reason' => $reason]);
                    $flagged++;
                }
            }
        });

        return ['series' => $series, 'flagged' => $flagged];
    }

    /**
     * @param  list<object{date: mixed, price: float|string}>  $rows  terurut menurut tanggal
     * @return array<int, string> indeks => alasan
     */
    public function detect(array $rows, float $threshold, int $maxRun, int $maxGap, float $tolerance = 0.3): array
    {
        $marks = [];
        $n = count($rows);
        $price = fn (int $i) => (float) $rows[$i]->price;
        $day = fn (int $i) => Carbon::parse((string) $rows[$i]->date)->startOfDay();
        $gapOk = fn (int $a, int $b) => $day($a)->diffInDays($day($b)) <= $maxGap;

        for ($i = 1; $i < $n; $i++) {
            if (isset($marks[$i])) {
                continue;
            }
            $base = $price($i - 1);
            if ($base <= 0 || ! $gapOk($i - 1, $i)) {
                continue;
            }
            $dev = ($price($i) - $base) / $base;
            if (abs($dev) <= $threshold) {
                continue;
            }
            $up = $dev > 0;

            // Cari ujung lonjakan (maks. $maxRun pengamatan) lalu titik kembali.
            for ($j = $i; $j < min($n - 1, $i + $maxRun); $j++) {
                $djBase = ($price($j) - $base) / $base;
                if (($up ? $djBase <= $threshold : $djBase >= -$threshold) || ($j > $i && ! $gapOk($j - 1, $j))) {
                    break; // tidak lagi menyimpang searah -> bukan pola lonjakan sederhana
                }
                $next = $j + 1;
                if (! $gapOk($j, $next)) {
                    break;
                }
                if (abs(($price($next) - $base) / $base) <= $tolerance) {
                    $reason = sprintf(
                        'Lonjakan %s %s%% dari Rp%s lalu kembali ke Rp%s',
                        $up ? 'naik' : 'turun',
                        number_format(abs($dev) * 100, 0, ',', '.'),
                        number_format($base, 0, ',', '.'),
                        number_format($price($next), 0, ',', '.'),
                    );
                    for ($k = $i; $k <= $j; $k++) {
                        $marks[$k] = $reason;
                    }
                    $i = $j;
                    break;
                }
            }
        }

        return $marks;
    }
}
