<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Siskaperbapo\PriceOutlierDetector;
use Illuminate\Console\Command;

/** Hitung ulang penanda pencilan harga SISKAPERBAPO (seluruh deret atau rentang tanggal). */
class SiskaperbapoOutliers extends Command
{
    protected $signature = 'ext:siskaperbapo-pencilan
        {--kabkota= : Kode kab/kota (default config)}
        {--from= : Tanggal awal (opsional)}
        {--to= : Tanggal akhir (opsional)}';

    protected $description = 'Tandai pencilan harga (lonjakan singkat yang langsung kembali) pada data SISKAPERBAPO';

    public function handle(PriceOutlierDetector $detector): int
    {
        $kabkota = (string) ($this->option('kabkota') ?: config('siskaperbapo.kabkota'));
        $result = $detector->recompute('siskaperbapo', $kabkota, $this->option('from') ?: null, $this->option('to') ?: null);
        $this->info("Pencilan SISKAPERBAPO {$kabkota}: {$result['flagged']} pengamatan ditandai dari {$result['series']} deret.");

        return self::SUCCESS;
    }
}
