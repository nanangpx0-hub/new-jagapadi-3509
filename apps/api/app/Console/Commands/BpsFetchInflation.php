<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\BpsIndicatorValue;
use App\Models\ExtFetchRun;
use App\Services\BpsDynamicTableClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tarik inflasi & IHK Kabupaten Jember dari tabel dinamis WebAPI BPS, satu
 * permintaan per variabel per tahun, ke `bps_indicator_values`.
 *
 *   php artisan bps:inflasi                    # tahun lalu & tahun ini
 *   php artisan bps:inflasi --from=2018        # isi ulang riwayat
 */
class BpsFetchInflation extends Command
{
    protected $signature = 'bps:inflasi
        {--from= : Tahun awal (default tahun lalu)}
        {--to= : Tahun akhir (default tahun ini)}
        {--var=* : ID variabel (default BPS_INFLASI_VAR_IDS)}';

    protected $description = 'Tarik inflasi & IHK Kabupaten Jember dari WebAPI BPS';

    public function handle(BpsDynamicTableClient $client): int
    {
        if (! $client->isConfigured()) {
            $this->warn('BPS_WEBAPI_KEY belum diisi; penarikan inflasi dilewati.');

            return self::SUCCESS;
        }
        $vars = array_map('intval', $this->option('var') ?: (array) config('bps.inflasi.var_ids'));
        if ($vars === []) {
            $this->error('ID variabel belum diatur. Jalankan `php artisan bps:webapi-cek` lalu isi BPS_INFLASI_VAR_IDS.');

            return self::FAILURE;
        }

        $domain = (string) config('bps.inflasi.domain');
        $from = (int) ($this->option('from') ?: (int) date('Y') - 1);
        $to = (int) ($this->option('to') ?: (int) date('Y'));

        $run = ExtFetchRun::create([
            'source' => 'bps_inflasi',
            'range_from' => "{$from}-01-01",
            'range_to' => "{$to}-12-31",
            'started_at' => now(),
            'total' => count($vars) * ($to - $from + 1),
            'status' => 'berjalan',
        ]);

        $ok = $empty = $failed = $rows = 0;
        $errors = [];
        $firstRequest = true;
        foreach ($vars as $varId) {
            for ($year = $from; $year <= $to; $year++) {
                if (! $firstRequest) {
                    $client->throttle();
                }
                $firstRequest = false;
                try {
                    $data = $client->variableData($domain, $varId, $year);
                } catch (Throwable $e) {
                    $failed++;
                    $errors[] = "var {$varId} {$year}: {$e->getMessage()}";

                    continue;
                }
                if ($data['rows'] === []) {
                    $empty++;

                    continue;
                }

                $now = now();
                $batch = array_map(fn ($r) => [
                    'domain' => $domain,
                    'var_id' => $varId,
                    'var_label' => mb_substr($data['var']['label'] ?: "Variabel {$varId}", 0, 255),
                    'unit' => $data['var']['unit'] !== null ? mb_substr($data['var']['unit'], 0, 60) : null,
                    'vervar' => mb_substr($r['vervar'], 0, 20),
                    'vervar_label' => mb_substr($r['vervar_label'], 0, 255),
                    'turvar' => mb_substr($r['turvar'], 0, 20),
                    'turvar_label' => $r['turvar_label'] !== '' ? mb_substr($r['turvar_label'], 0, 255) : null,
                    'year' => $r['year'],
                    'period' => $r['period'],
                    'period_label' => mb_substr($r['period_label'], 0, 40),
                    'value' => $r['value'],
                    'base_year' => $this->baseYear($r['year']),
                    'fetched_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $data['rows']);

                BpsIndicatorValue::upsert($batch, ['domain', 'var_id', 'vervar', 'turvar', 'year', 'period'], [
                    'var_label', 'unit', 'vervar_label', 'turvar_label', 'period_label', 'value', 'base_year', 'fetched_at', 'updated_at',
                ]);
                $ok++;
                $rows += count($batch);
                $this->line("… var {$varId} {$year}: ".count($batch).' nilai');
            }
        }

        $status = $ok === 0 && $failed > 0 ? 'gagal' : ($failed > 0 ? 'sebagian' : 'selesai');
        $run->update([
            'finished_at' => now(),
            'ok' => $ok,
            'empty' => $empty,
            'failed' => $failed,
            'rows_saved' => $rows,
            'status' => $status,
            'message' => $errors === [] ? null : mb_substr(implode("\n", $errors), 0, 5000),
        ]);
        $summary = "BPS inflasi {$from}–{$to}: {$ok} ok, {$empty} kosong, {$failed} gagal, {$rows} nilai.";
        Log::info($summary);
        $this->info($summary);

        return $status === 'gagal' ? self::FAILURE : self::SUCCESS;
    }

    /** Tahun dasar IHK yang berlaku untuk tahun data (config bps.inflasi.base_years). */
    private function baseYear(int $year): ?int
    {
        foreach ((array) config('bps.inflasi.base_years') as $base => $range) {
            if ($year >= (int) $range[0] && $year <= (int) $range[1]) {
                return (int) $base;
            }
        }

        return null;
    }
}
