<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BpsDynamicTableClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * Uji koneksi & kunci WebAPI BPS, lalu cari variabel tabel dinamis (default:
 * inflasi/IHK di domain Kabupaten Jember 3509). ID yang cocok diisi ke
 * BPS_INFLASI_VAR_IDS di .env.
 */
class BpsWebApiCheck extends Command
{
    protected $signature = 'bps:webapi-cek
        {--domain= : Kode domain BPS (default config bps.inflasi.domain = 3509)}
        {--keyword=* : Kata kunci (default: inflasi, indeks harga konsumen)}';

    protected $description = 'Uji kunci WebAPI BPS dan cari ID variabel inflasi/IHK';

    public function handle(BpsDynamicTableClient $client): int
    {
        if (! $client->isConfigured()) {
            $this->error('BPS_WEBAPI_KEY belum diisi di apps/api/.env. Daftar gratis di https://webapi.bps.go.id/developer/ lalu isi kuncinya.');

            return self::FAILURE;
        }

        $domain = (string) ($this->option('domain') ?: config('bps.inflasi.domain'));
        $keywords = $this->option('keyword') ?: (array) config('bps.inflasi.keywords');
        $found = [];

        try {
            foreach (array_values($keywords) as $i => $keyword) {
                if ($i > 0) {
                    $client->throttle();
                }
                foreach ($client->searchVariables($domain, (string) $keyword) as $var) {
                    $found[$var['var_id']] = $var;
                }
            }
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        ksort($found);
        $this->info('Koneksi & kunci WebAPI BPS OK. Variabel ditemukan di domain '.$domain.': '.count($found));
        $this->table(['var_id', 'Judul', 'Satuan', 'Subjek'], array_map(
            fn ($v) => [$v['var_id'], $v['title'], $v['unit'] ?? '', $v['subject'] ?? ''],
            array_values($found)
        ));
        if ($found !== []) {
            $this->line('Isi ID yang dipakai ke .env, mis.: BPS_INFLASI_VAR_IDS='.implode(',', array_slice(array_keys($found), 0, 3)));
        }

        return self::SUCCESS;
    }
}
