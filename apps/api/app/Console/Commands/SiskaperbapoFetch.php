<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ExtFetchRun;
use App\Models\ExtPriceObservation;
use App\Models\ExtPriceSnapshot;
use App\Services\Siskaperbapo\PriceOutlierDetector;
use App\Services\Siskaperbapo\SiskaperbapoClient;
use App\Services\Siskaperbapo\SiskaperbapoParser;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Tarik harga konsumen rata-rata kab/kota dari SISKAPERBAPO per tanggal.
 *
 *   php artisan ext:siskaperbapo                      # kemarin & hari ini (jadwal harian)
 *   php artisan ext:siskaperbapo --from=2018-01-01    # backfill; tanggal yang sudah ada dilewati
 *
 * Dapat dilanjutkan bila terhenti. Dua hari terakhir selalu ditarik ulang karena
 * harga hari berjalan masih bisa berubah.
 */
class SiskaperbapoFetch extends Command
{
    protected $signature = 'ext:siskaperbapo
        {--from= : Tanggal awal (YYYY-MM-DD), default kemarin}
        {--to= : Tanggal akhir (YYYY-MM-DD), default hari ini}
        {--kabkota= : Kode kab/kota SISKAPERBAPO, default config (jemberkab)}
        {--force : Tarik ulang walau tanggal sudah tersimpan}
        {--max-failures=5 : Berhenti setelah N kegagalan beruntun (kemungkinan diblokir/situs turun)}';

    protected $description = 'Tarik harga konsumen bahan pokok SISKAPERBAPO (Disperindag Jatim) per tanggal';

    private const SOURCE = 'siskaperbapo';

    private const LEVEL = 'konsumen';

    public function handle(SiskaperbapoClient $client, SiskaperbapoParser $parser, PriceOutlierDetector $outliers): int
    {
        if (! config('siskaperbapo.enabled')) {
            $this->warn('Integrasi SISKAPERBAPO dinonaktifkan.');

            return self::SUCCESS;
        }

        $tz = (string) config('app.timezone');
        $today = Carbon::now($tz)->startOfDay();
        $from = Carbon::parse((string) ($this->option('from') ?: $today->copy()->subDay()->toDateString()), $tz)->startOfDay();
        $to = Carbon::parse((string) ($this->option('to') ?: $today->toDateString()), $tz)->startOfDay();
        if ($to->gt($today)) {
            $to = $today->copy();
        }
        if ($from->gt($to)) {
            $this->error('Rentang tanggal tidak valid.');

            return self::FAILURE;
        }

        $kabkota = (string) ($this->option('kabkota') ?: config('siskaperbapo.kabkota'));
        $force = (bool) $this->option('force');
        $maxFailures = max(1, (int) $this->option('max-failures'));
        $refreshAfter = $today->copy()->subDay();

        $existing = ExtPriceSnapshot::where('source', self::SOURCE)->where('level', self::LEVEL)
            ->where('kabkota', $kabkota)->where('market', '')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('status', ['ok', 'kosong'])
            ->pluck('date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->flip();

        $total = (int) $from->diffInDays($to) + 1;
        $run = ExtFetchRun::create([
            'source' => self::SOURCE,
            'range_from' => $from->toDateString(),
            'range_to' => $to->toDateString(),
            'started_at' => now(),
            'total' => $total,
            'status' => 'berjalan',
        ]);

        $ok = $empty = $skipped = $failed = $rows = $streak = 0;
        $errors = [];
        $requested = 0;
        $aborted = false;

        for ($date = $from->copy(); $date->lte($to); $date->addDay()) {
            $tanggal = $date->toDateString();
            if (! $force && isset($existing[$tanggal]) && $date->lt($refreshAfter)) {
                $skipped++;

                continue;
            }

            if ($requested > 0) {
                $client->throttle();
            }
            $requested++;

            try {
                $html = $client->consumerTableHtml($tanggal, $kabkota);
                $streak = 0;
            } catch (Throwable $e) {
                $failed++;
                $streak++;
                $errors[] = $e->getMessage();
                $this->saveSnapshot($tanggal, $kabkota, [], 0, 'gagal', null, $e->getMessage());
                if ($streak >= $maxFailures) {
                    $aborted = true;
                    $errors[] = "Dihentikan setelah {$streak} kegagalan beruntun.";
                    break;
                }

                continue;
            }

            $rawPath = $this->storeRaw($kabkota, $tanggal, $html);
            $parsed = $parser->parseConsumer($html);

            if ($parsed['tanggal'] !== $tanggal || $parsed['items'] === []) {
                $empty++;
                $msg = $parsed['tanggal'] !== $tanggal
                    ? 'Tanggal pada respons ('.($parsed['tanggal'] ?? 'tidak ada').') tidak sesuai permintaan.'
                    : 'Tidak ada harga pada tanggal ini.';
                $this->saveSnapshot($tanggal, $kabkota, $parsed['pasar'], 0, 'kosong', $rawPath, $msg);

                continue;
            }

            $rows += $this->saveObservations($tanggal, $kabkota, $parsed['items']);
            $this->saveSnapshot($tanggal, $kabkota, $parsed['pasar'], count($parsed['items']), 'ok', $rawPath, null);
            $ok++;

            if ($requested % 50 === 0) {
                $this->line("… {$tanggal}: {$ok} ok, {$empty} kosong, {$failed} gagal, {$skipped} dilewati");
            }
        }

        if ($ok > 0) {
            // Tandai ulang pencilan di sekitar tanggal yang baru ditarik.
            $marked = $outliers->recompute(self::SOURCE, $kabkota, $from->toDateString(), $to->toDateString());
            $this->line("… pencilan ditandai ulang: {$marked['flagged']}");
        }

        $status = $aborted || ($ok === 0 && $requested > 0) ? 'gagal' : (($failed + $empty) > 0 ? 'sebagian' : 'selesai');
        $run->update([
            'finished_at' => now(),
            'ok' => $ok,
            'empty' => $empty,
            'skipped' => $skipped,
            'failed' => $failed,
            'rows_saved' => $rows,
            'status' => $status,
            'message' => $errors === [] ? null : mb_substr(implode("\n", array_slice($errors, -50)), 0, 5000),
        ]);

        $summary = "SISKAPERBAPO {$kabkota} {$from->toDateString()}..{$to->toDateString()}: {$ok} ok, {$empty} kosong, {$failed} gagal, {$skipped} dilewati, {$rows} harga disimpan.";
        Log::info($summary);
        $this->info($summary);

        return $status === 'gagal' ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @param  list<array{id: int, nama: string, kelompok: string|null, satuan: string|null, harga: float, harga_kemarin: float|null}>  $items
     */
    private function saveObservations(string $tanggal, string $kabkota, array $items): int
    {
        /** @var array<int, array{kode: string, komoditas: string|null}> $map */
        $map = (array) config('siskaperbapo.commodity_map', []);
        $now = now();
        $rows = [];
        foreach ($items as $item) {
            $rows[$item['id']] = [
                'source' => self::SOURCE,
                'level' => self::LEVEL,
                'date' => $tanggal,
                'kabkota' => $kabkota,
                'market' => '',
                'source_item_id' => $item['id'],
                'item_name' => mb_substr($item['nama'], 0, 120),
                'item_group' => $item['kelompok'] !== null ? mb_substr($item['kelompok'], 0, 80) : null,
                'unit' => $item['satuan'] !== null ? mb_substr($item['satuan'], 0, 30) : null,
                'kode' => $map[$item['id']]['kode'] ?? null,
                'commodity' => $map[$item['id']]['komoditas'] ?? null,
                'price' => $item['harga'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($tanggal, $kabkota, $rows): void {
            ExtPriceObservation::where('source', self::SOURCE)->where('level', self::LEVEL)
                ->where('date', $tanggal)->where('kabkota', $kabkota)->where('market', '')
                ->delete();
            ExtPriceObservation::insert(array_values($rows));
        });

        return count($rows);
    }

    /** @param list<string> $markets */
    private function saveSnapshot(string $tanggal, string $kabkota, array $markets, int $count, string $status, ?string $rawPath, ?string $message): void
    {
        ExtPriceSnapshot::updateOrCreate(
            ['source' => self::SOURCE, 'level' => self::LEVEL, 'date' => $tanggal, 'kabkota' => $kabkota, 'market' => ''],
            [
                'markets' => $markets,
                'item_count' => $count,
                'status' => $status,
                'raw_path' => $rawPath,
                'message' => $message !== null ? mb_substr($message, 0, 1000) : null,
                'fetched_at' => now(),
            ],
        );
    }

    private function storeRaw(string $kabkota, string $tanggal, string $html): string
    {
        $path = trim((string) config('siskaperbapo.raw_disk_path'), '/')."/{$kabkota}/".substr($tanggal, 0, 4)."/{$tanggal}.html.gz";
        Storage::disk('local')->put($path, (string) gzencode($html, 6));

        return $path;
    }
}
