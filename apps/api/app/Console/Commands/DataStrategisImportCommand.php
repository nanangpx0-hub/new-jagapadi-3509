<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\DataStrategis\AtapPadiImporter;
use App\Services\DataStrategis\FasePadiImporter;
use App\Services\DataStrategis\FenomenaImporter;
use App\Services\DataStrategis\ImportResult;
use App\Services\DataStrategis\KsaKabImporter;
use App\Services\DataStrategis\KsaKecamatanImporter;
use App\Services\DataStrategis\ProvitasImporter;
use App\Services\DataStrategis\UbinanImporter;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Artisan command idempoten untuk mengimpor data strategis BPS (KSA, ATAP, Fase, Provitas, Ubinan, Fenomena).
 */
final class DataStrategisImportCommand extends Command
{
    protected $signature = 'data-strategis:import
        {jenis : Jenis impor (atap-padi|ksa-kab|fase-padi|provitas|ksa-kecamatan|ubinan|fenomena|all)}
        {--file= : Impor satu berkas spesifik saja}
        {--dry-run : Validasi & ringkasan tanpa menulis ke database}
        {--force : Abaikan pemeriksaan duplikasi sha256}';

    protected $description = 'Impor data strategis BPS (ATAP, KSA bulanan, fase padi, provitas, KSA kecamatan, ubinan, fenomena)';

    public function __construct(
        private readonly AtapPadiImporter $atapPadi,
        private readonly KsaKabImporter $ksaKab,
        private readonly FasePadiImporter $fasePadi,
        private readonly ProvitasImporter $provitas,
        private readonly KsaKecamatanImporter $ksaKecamatan,
        private readonly UbinanImporter $ubinan,
        private readonly FenomenaImporter $fenomena,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $jenis = strtolower(trim((string) $this->argument('jenis')));
        $singleFile = $this->option('file') ? (string) $this->option('file') : null;
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $validTypes = ['atap-padi', 'ksa-kab', 'fase-padi', 'provitas', 'ksa-kecamatan', 'ubinan', 'fenomena', 'all'];
        if (! in_array($jenis, $validTypes, true)) {
            $this->error('Jenis impor tidak dikenali. Pilihan: '.implode(', ', $validTypes));

            return self::FAILURE;
        }

        $basePath = rtrim((string) config('bps.data_strategis.raw_path', ''), '\\/');
        if ($singleFile === null && ($basePath === '' || ! is_dir($basePath))) {
            $this->error('DATA_STRATEGIS_PATH belum diatur atau folder tidak ditemukan. Setel env DATA_STRATEGIS_PATH atau gunakan --file=.');

            return self::FAILURE;
        }

        if ($dryRun) {
            $this->warn('[DRY-RUN] Tidak ada perubahan yang ditulis ke database.');
        }

        $typesToRun = $jenis === 'all'
            ? ['atap-padi', 'ksa-kab', 'fase-padi', 'provitas', 'ksa-kecamatan']
            : [$jenis];

        $totalInserted = 0;
        $totalUpdated = 0;
        $totalRejected = 0;

        foreach ($typesToRun as $type) {
            $files = $singleFile !== null
                ? [$singleFile]
                : $this->discoverFiles($basePath, $type);

            if ($files === []) {
                $this->warn("[{$type}] Tidak ada berkas sumber ditemukan.");

                continue;
            }

            $this->info("=== Memproses [{$type}] (".count($files).' berkas) ===');

            foreach ($files as $file) {
                if (! is_file($file)) {
                    $this->error("  Berkas tidak ditemukan: {$file}");

                    continue;
                }

                $res = $this->runImporter($type, $file, $dryRun, $force);
                $this->printResult($res);

                $totalInserted += $res->inserted;
                $totalUpdated += $res->updated;
                $totalRejected += $res->rejectedTotal();
            }
        }

        $this->newLine();
        $this->info(sprintf(
            'Selesai. Total insert: %d | update: %d | tolak: %d',
            $totalInserted,
            $totalUpdated,
            $totalRejected
        ));

        return self::SUCCESS;
    }

    private function runImporter(string $type, string $file, bool $dryRun, bool $force): ImportResult
    {
        return match ($type) {
            'atap-padi' => $this->atapPadi->import($file, $dryRun, $force),
            'ksa-kab' => $this->ksaKab->import($file, $dryRun, $force),
            'fase-padi' => $this->fasePadi->import($file, $dryRun, $force),
            'provitas' => $this->provitas->import($file, $dryRun, $force),
            'ksa-kecamatan' => $this->ksaKecamatan->import($file, $dryRun, $force),
            'ubinan' => $this->ubinan->import($file, $dryRun, $force),
            'fenomena' => $this->fenomena->import($file, $dryRun, $force),
            default => new ImportResult($type, basename($file), ''),
        };
    }

    /**
     * Temukan berkas sumber untuk jenis tertentu (berurutan terlama -> terbaru),
     * melewati _duplikat, varian, file berakhiran " edit.xlsx", dan duplikat (1)/(2).
     *
     * @return list<string>
     */
    private function discoverFiles(string $basePath, string $type): array
    {
        $ds = DIRECTORY_SEPARATOR;

        return match ($type) {
            'atap-padi' => $this->globXlsx($basePath.$ds.'01_tanaman_pangan'.$ds.'padi'.$ds.'angka_tetap', '/Angka Tetap/i'),
            'ksa-kab' => $this->globXlsx($basePath.$ds.'01_tanaman_pangan'.$ds.'padi'.$ds.'ksa_bulanan', '/^\d{4}\.\d{2}\s+KSA Jatim\.xlsx$/i'),
            'fase-padi' => $this->discoverYearScopedXlsx($basePath.$ds.'01_tanaman_pangan'.$ds.'padi'.$ds.'ksa_bulanan', '/35_Penghitungan Fase Amat Padi/i'),
            'provitas' => $this->globXlsx($basePath.$ds.'01_tanaman_pangan'.$ds.'padi'.$ds.'evaluasi_provitas', '/Evaluasi Provitas/i'),
            'ksa-kecamatan' => $this->discoverYearScopedXlsx($basePath.$ds.'01_tanaman_pangan'.$ds.'padi'.$ds.'ksa_bulanan', '/^20\d{2}_\d{2}_Hasil KSA .+_3500\.xlsx$/i'),
            'ubinan' => $this->discoverYearScopedXlsx($basePath.$ds.'01_tanaman_pangan'.$ds.'ubinan'.$ds.'raw', '/^raw_ubinan_sr\s*\d+\s*20\d{2}\.xlsx$/i'),
            'fenomena' => array_merge(
                $this->globXlsx($basePath.$ds.'01_tanaman_pangan'.$ds.'padi'.$ds.'fenomena', '/Fenomena KSA/i'),
                $this->globXlsx($basePath.$ds.'01_tanaman_pangan'.$ds.'ubinan'.$ds.'fenomena', '/Fenomena Ubinan/i'),
            ),
            default => [],
        };
    }

    /**
     * Pindai semua subfolder tahun (`20\d{2}`) secara berurutan, dengan fallback file
     * di level teratas folder induk agar tetap kompatibel dengan struktur folder datar.
     *
     * @return list<string>
     */
    private function discoverYearScopedXlsx(string $baseDir, string $nameRegex): array
    {
        if (! is_dir($baseDir)) {
            return [];
        }

        $entries = scandir($baseDir);
        if ($entries === false) {
            return [];
        }

        $yearDirs = [];
        $found = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = $baseDir.DIRECTORY_SEPARATOR.$entry;
            if (is_dir($full) && preg_match('/^20\d{2}$/', $entry) === 1) {
                $yearDirs[] = $full;

                continue;
            }
            if (is_file($full) && $this->matchesXlsxFile($full, $entry, $nameRegex)) {
                $found[] = $full;
            }
        }

        sort($yearDirs, SORT_NATURAL);
        foreach ($yearDirs as $yearDir) {
            foreach ($this->globXlsx($yearDir, $nameRegex) as $path) {
                $found[] = $path;
            }
        }

        $found = array_values(array_unique($found));
        sort($found, SORT_NATURAL);

        return $found;
    }

    /** @return list<string> */
    private function globXlsx(string $dir, string $nameRegex): array
    {
        if (! is_dir($dir)) {
            return [];
        }
        $found = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
        /** @var SplFileInfo $file */
        foreach ($it as $file) {
            if (! $file->isFile()) {
                continue;
            }
            $full = $file->getPathname();
            $name = $file->getFilename();
            if ($this->matchesXlsxFile($full, $name, $nameRegex)) {
                $found[] = $full;
            }
        }
        sort($found, SORT_NATURAL);

        return $found;
    }

    private function matchesXlsxFile(string $fullPath, string $fileName, string $nameRegex): bool
    {
        if (! str_ends_with(strtolower($fileName), '.xlsx')) {
            return false;
        }
        // Lewati _duplikat, varian, " edit.xlsx", (1)/(2), dan file temp Excel ~$
        if (preg_match('/(?:[\\\\\/]_duplikat[\\\\\/]|[\\\\\/]varian[\\\\\/]|\s+edit\.xlsx$|\([12]\)\.xlsx$)/i', $fullPath) === 1
            || str_starts_with($fileName, '~$')) {
            return false;
        }

        return preg_match($nameRegex, $fileName) === 1;
    }

    private function printResult(ImportResult $res): void
    {
        if ($res->duplicateSkipped) {
            $this->line("  [LEWATI] {$res->fileName} — {$res->note}");

            return;
        }
        $this->line(sprintf(
            '  [OK] %s | baca=%d | insert=%d | update=%d | lewati=%d | tolak=%d',
            $res->fileName,
            $res->rowsTotal,
            $res->inserted,
            $res->updated,
            $res->skipped,
            $res->rejectedTotal()
        ));
        foreach ($res->topRejectionReasons(3) as $reason) {
            $this->warn("       -> tolak ({$reason['jumlah']}x): {$reason['alasan']}");
        }
    }
}
