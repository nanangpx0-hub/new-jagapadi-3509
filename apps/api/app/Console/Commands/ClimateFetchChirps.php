<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\ClimateDaily;
use App\Models\ExtFetchRun;
use App\Services\ClimateServClient;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Curah hujan harian CHIRPS rata-rata per poligon kecamatan (gabungan poligon SLS),
 * dihitung oleh ClimateSERV. Satu permintaan per kecamatan untuk seluruh rentang.
 *
 *   php artisan ext:climate-chirps                    # lanjut dari data terakhir
 *   php artisan ext:climate-chirps --from=2018-01-01  # backfill
 */
class ClimateFetchChirps extends Command
{
    protected $signature = 'ext:climate-chirps
        {--from= : Tanggal awal (YYYY-MM-DD); default sehari setelah data terakhir}
        {--to= : Tanggal akhir (YYYY-MM-DD); default kemarin (CHIRPS final tertunda ±7 minggu)}
        {--district= : Hanya kecamatan dengan id ini}';

    protected $description = 'Tarik curah hujan harian CHIRPS per poligon kecamatan (ClimateSERV) ke climate_daily';

    private const SOURCE = 'chirps';

    public function handle(ClimateServClient $client): int
    {
        if (! config('climate.enabled')) {
            $this->warn('Integrasi cuaca historis dinonaktifkan.');

            return self::SUCCESS;
        }

        $to = (string) ($this->option('to') ?: Carbon::now((string) config('app.timezone'))->subDay()->toDateString());
        $geometries = $this->districtGeometries($this->option('district') ? (int) $this->option('district') : null);

        $run = ExtFetchRun::create([
            'source' => self::SOURCE,
            'range_from' => $this->option('from') ?: null,
            'range_to' => $to,
            'started_at' => now(),
            'total' => count($geometries),
            'status' => 'berjalan',
        ]);

        $ok = $failed = $skipped = $rows = 0;
        $errors = [];
        $first = true;

        foreach ($geometries as $districtId => $item) {
            $from = (string) ($this->option('from') ?: $this->resumeFrom($districtId));
            if ($from > $to) {
                $skipped++;

                continue;
            }
            if (! $first) {
                $client->throttle();
            }
            $first = false;

            try {
                $series = $client->chirpsDailyAverage($item['geojson'], $from, $to);
            } catch (Throwable $e) {
                $failed++;
                $errors[] = "{$item['name']}: {$e->getMessage()}";

                continue;
            }

            $now = now();
            $batch = [];
            foreach ($series as $date => $rain) {
                $batch[] = [
                    'district_id' => $districtId,
                    'date' => $date,
                    'source' => self::SOURCE,
                    'rain_mm' => round($rain, 2),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            foreach (array_chunk($batch, 500) as $chunk) {
                ClimateDaily::upsert($chunk, ['district_id', 'date', 'source'], ['rain_mm', 'updated_at']);
            }
            $ok++;
            $rows += count($batch);
            $last = array_key_last($series) ?? '-';
            $this->line("… {$item['name']}: {$from}..{$last}, ".count($batch).' hari');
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

        $summary = "CHIRPS: {$ok} kecamatan ok, {$failed} gagal, {$skipped} dilewati, {$rows} hari disimpan.";
        Log::info($summary);
        $this->info($summary);

        return $status === 'gagal' ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Poligon kecamatan (Polygon tunggal tanpa lubang): geom kecamatan bila ada,
     * selain itu gabungan poligon SLS.
     *
     * @return array<int, array{name: string, geojson: string}>
     */
    private function districtGeometries(?int $only): array
    {
        $tolerance = (float) config('climate.chirps.simplify_degrees', 0.003);
        // Gabungan poligon SLS sering menyisakan celah/lubang kecil (MultiPolygon) yang
        // ditolak ClimateSERV (HTTP 400). Rapatkan celah ±100 m (buffer +/-), ambil bagian
        // terbesar, isi lubang, lalu sederhanakan.
        $rows = DB::select(
            'select d.id, d.name,
                    ST_AsGeoJSON(ST_SimplifyPreserveTopology(ST_MakePolygon(ST_ExteriorRing(part.geom)), ?), 4) as geojson
               from districts d
               left join (
                    select district_id, ST_Union(ST_MakeValid(geom)) as u
                      from sls where geom is not null group by district_id
               ) s on s.district_id = d.id
               left join lateral (
                    select dmp.geom
                      from ST_Dump(ST_Buffer(ST_Buffer(coalesce(d.geom, s.u), 0.001), -0.001)) as dmp
                     order by ST_Area(dmp.geom) desc
                     limit 1
               ) part on true
              where (?::bigint is null or d.id = ?::bigint)
              order by d.code',
            [$tolerance, $only, $only]
        );

        $out = [];
        foreach ($rows as $row) {
            if ($row->geojson !== null) {
                $out[(int) $row->id] = ['name' => (string) $row->name, 'geojson' => (string) $row->geojson];
            }
        }

        return $out;
    }

    private function resumeFrom(int $districtId): string
    {
        $last = ClimateDaily::where('district_id', $districtId)->where('source', self::SOURCE)->max('date');

        return $last === null
            ? (string) config('climate.backfill_from', '2018-01-01')
            : Carbon::parse((string) $last)->addDay()->toDateString();
    }
}
