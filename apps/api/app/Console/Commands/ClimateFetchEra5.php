<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ClimateDaily;
use App\Models\District;
use App\Models\ExtFetchRun;
use App\Services\OpenMeteoArchiveClient;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Tarik cuaca harian historis (reanalisis ERA5 via Open-Meteo) untuk titik pusat
 * tiap kecamatan. Satu permintaan per kecamatan untuk seluruh rentang.
 *
 *   php artisan ext:climate-era5                    # lanjut dari data terakhir (−14 hari) s.d. kemarin
 *   php artisan ext:climate-era5 --from=2018-01-01  # backfill
 */
class ClimateFetchEra5 extends Command
{
    protected $signature = 'ext:climate-era5
        {--from= : Tanggal awal (YYYY-MM-DD); default lanjut dari data terakhir}
        {--to= : Tanggal akhir (YYYY-MM-DD); default kemarin}
        {--district= : Hanya kecamatan dengan id ini}';

    protected $description = 'Tarik cuaca harian historis ERA5 (Open-Meteo) per kecamatan ke climate_daily';

    private const SOURCE = 'era5';

    public function handle(OpenMeteoArchiveClient $client): int
    {
        if (! config('climate.enabled')) {
            $this->warn('Integrasi cuaca historis dinonaktifkan.');

            return self::SUCCESS;
        }

        $tz = (string) config('app.timezone');
        $yesterday = Carbon::now($tz)->subDay()->toDateString();
        $to = (string) ($this->option('to') ?: $yesterday);
        if ($to > $yesterday) {
            $to = $yesterday;
        }

        $districts = District::query()
            ->whereNotNull('latitude')->whereNotNull('longitude')
            ->when($this->option('district'), fn ($q) => $q->where('id', (int) $this->option('district')))
            ->orderBy('code')
            ->get(['id', 'name', 'latitude', 'longitude']);

        $run = ExtFetchRun::create([
            'source' => self::SOURCE,
            'range_from' => $this->option('from') ?: null,
            'range_to' => $to,
            'started_at' => now(),
            'total' => $districts->count(),
            'status' => 'berjalan',
        ]);

        $ok = $failed = $skipped = $rows = 0;
        $errors = [];

        foreach ($districts->values() as $i => $district) {
            $from = (string) ($this->option('from') ?: $this->resumeFrom($district->id));
            if ($from > $to) {
                $skipped++;

                continue;
            }
            if ($i > 0) {
                $client->throttle();
            }

            try {
                $result = $client->daily((float) $district->latitude, (float) $district->longitude, $from, $to);
            } catch (Throwable $e) {
                $failed++;
                $errors[] = "{$district->name}: {$e->getMessage()}";

                continue;
            }

            $now = now();
            $batch = [];
            foreach ($result['days'] as $day) {
                $batch[] = [
                    'district_id' => $district->id,
                    'date' => $day['date'],
                    'source' => self::SOURCE,
                    'rain_mm' => $day['rain_mm'] ?? null,
                    't_max_c' => $day['t_max_c'] ?? null,
                    't_min_c' => $day['t_min_c'] ?? null,
                    't_mean_c' => $day['t_mean_c'] ?? null,
                    'rh_mean_pct' => $day['rh_mean_pct'] ?? null,
                    'wind_max_kmh' => $day['wind_max_kmh'] ?? null,
                    'et0_mm' => $day['et0_mm'] ?? null,
                    'grid_lat' => $result['grid_lat'],
                    'grid_lon' => $result['grid_lon'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($batch, 500) as $chunk) {
                ClimateDaily::upsert($chunk, ['district_id', 'date', 'source'], [
                    'rain_mm', 't_max_c', 't_min_c', 't_mean_c', 'rh_mean_pct', 'wind_max_kmh', 'et0_mm',
                    'grid_lat', 'grid_lon', 'updated_at',
                ]);
            }
            $ok++;
            $rows += count($batch);
            $this->line("… {$district->name}: {$from}..{$to}, ".count($batch).' hari');
        }

        $status = $ok === 0 && $failed > 0 ? 'gagal' : ($failed > 0 ? 'sebagian' : 'selesai');
        $run->update([
            'finished_at' => now(),
            'ok' => $ok,
            'failed' => $failed,
            'skipped' => $skipped,
            'rows_saved' => $rows,
            'status' => $status,
            'message' => $errors === [] ? null : mb_substr(implode("\n", $errors), 0, 5000),
        ]);

        $summary = "ERA5: {$ok} kecamatan ok, {$failed} gagal, {$skipped} dilewati, {$rows} hari disimpan.";
        Log::info($summary);
        $this->info($summary);

        return $status === 'gagal' ? self::FAILURE : self::SUCCESS;
    }

    /** Lanjut dari data terakhir dikurangi jendela revisi, atau dari awal backfill. */
    private function resumeFrom(int $districtId): string
    {
        $last = ClimateDaily::where('district_id', $districtId)->where('source', self::SOURCE)->max('date');
        if ($last === null) {
            return (string) config('climate.backfill_from', '2018-01-01');
        }

        return Carbon::parse((string) $last)->subDays((int) config('climate.era5.refresh_days', 14))->toDateString();
    }
}
