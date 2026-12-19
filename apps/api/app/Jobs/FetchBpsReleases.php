<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\BpsRelease;
use App\Services\BpsWebApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** Tarik seri rilis BPS dari WebAPI ke tabel `bps_releases` (P3-5). */
final class FetchBpsReleases implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly int $year) {}

    public function handle(BpsWebApiClient $client): void
    {
        if (! $client->isConfigured()) {
            Log::info('BPS WebAPI: kunci belum dikonfigurasi (BPS_WEBAPI_KEY); penarikan rilis dilewati.');

            return;
        }

        $rows = $client->fetchReleases($this->year);
        foreach ($rows as $row) {
            if ($row['indikator'] === '' || $row['periode'] === '') {
                continue;
            }
            BpsRelease::updateOrCreate([
                'indicator' => $row['indikator'],
                'commodity' => $row['komoditas'],
                'year' => $row['tahun'],
                'period' => $row['periode'],
            ], [
                'value' => $row['nilai'],
                'status' => $row['status'],
                'source' => $row['sumber'] ?? 'WebAPI BPS',
            ]);
        }

        Log::info('BPS WebAPI: '.count($rows).' rilis tahun '.$this->year.' diproses.');
    }
}
