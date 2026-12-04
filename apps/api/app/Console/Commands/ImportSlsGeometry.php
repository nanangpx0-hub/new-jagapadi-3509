<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Sls;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ImportSlsGeometry extends Command
{
    protected $signature = 'sls:import-geometry
        {--path= : Lokasi berkas GeoJSON batas SLS}
        {--period= : Periode SLS target (default: Sls::activePeriod())}
        {--chunk=500 : Jumlah baris per batch INSERT}';

    protected $description = 'Impor geometri (poligon) SLS dari GeoJSON ke kolom sls.geom & sls.centroid (PostGIS).';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('Impor geometri SLS memerlukan koneksi PostgreSQL dengan PostGIS.');

            return self::FAILURE;
        }

        $path = (string) ($this->option('path') ?: $this->defaultPath());
        if (! is_file($path) || ! is_readable($path)) {
            $this->error("Berkas GeoJSON tidak ditemukan atau tidak dapat dibaca: {$path}");

            return self::FAILURE;
        }

        $chunkSize = max(1, (int) $this->option('chunk'));
        $periodOption = $this->option('period');
        $period = is_string($periodOption) && trim($periodOption) !== ''
            ? trim($periodOption)
            : Sls::activePeriod();

        // Berkas kabupaten ±40 MB; naikkan batas memori agar dekode JSON tidak gagal.
        ini_set('memory_limit', '2048M');

        $this->info("Membaca {$path} …");
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data) || ($data['type'] ?? null) !== 'FeatureCollection' || ! is_array($data['features'] ?? null)) {
            $this->error('Berkas harus berupa GeoJSON FeatureCollection.');

            return self::FAILURE;
        }

        /** @var array<string, string> $rows idsubsls => GeoJSON geometry (unit = sub-SLS) */
        $rows = [];
        $skipped = 0;
        foreach ($data['features'] as $feature) {
            $props = is_array($feature) ? ($feature['properties'] ?? null) : null;
            $geometry = is_array($feature) ? ($feature['geometry'] ?? null) : null;
            $idsls = is_array($props) ? ($props['idsubsls'] ?? null) : null;
            if ((! is_string($idsls) || trim($idsls) === '') && is_array($props) && is_string($props['idsls'] ?? null)) {
                // Berkas lama tanpa idsubsls: anggap sub-SLS "00".
                $idsls = $props['idsls'].str_pad((string) ($props['kdsubsls'] ?? '00'), 2, '0', STR_PAD_LEFT);
            }

            if (! is_string($idsls) || trim($idsls) === '') {
                $skipped++;

                continue;
            }
            if (! is_array($geometry) || ! in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true)) {
                $skipped++;

                continue;
            }

            $encoded = json_encode($geometry);
            if ($encoded === false) {
                $skipped++;

                continue;
            }

            $rows[$idsls] = $encoded;
        }

        unset($data);

        if ($rows === []) {
            $this->warn('Tidak ada fitur poligon valid untuk diimpor.');

            return self::SUCCESS;
        }

        $this->info('Mengimpor '.number_format(count($rows), 0, ',', '.').' poligon SLS …');

        $imported = 0;
        $unmatched = 0;
        DB::transaction(function () use ($rows, $chunkSize, $period, &$imported, &$unmatched): void {
            DB::statement('CREATE TEMP TABLE tmp_sls_geo (idsls text PRIMARY KEY, geojson text NOT NULL) ON COMMIT DROP');

            foreach (array_chunk($rows, $chunkSize, true) as $chunk) {
                $placeholders = [];
                $bindings = [];
                foreach ($chunk as $idsls => $geojson) {
                    $placeholders[] = '(?, ?)';
                    $bindings[] = $idsls;
                    $bindings[] = $geojson;
                }
                DB::insert(
                    'INSERT INTO tmp_sls_geo (idsls, geojson) VALUES '.implode(', ', $placeholders),
                    $bindings
                );
            }

            $normalized = 'ST_Multi(ST_Force2D(ST_SetSRID(ST_GeomFromGeoJSON(tmp_sls_geo.geojson), 4326)))';
            $periodClause = $period !== null ? ' AND sls.period = ?' : '';
            $updateBindings = $period !== null ? [$period] : [];
            $imported = DB::update(<<<SQL
                UPDATE sls
                SET geom = {$normalized},
                    centroid = ST_Centroid({$normalized}),
                    updated_at = now()
                FROM tmp_sls_geo
                WHERE sls.idsubsls = tmp_sls_geo.idsls
                  AND ST_IsValid(ST_SetSRID(ST_GeomFromGeoJSON(tmp_sls_geo.geojson), 4326)){$periodClause}
            SQL, $updateBindings);

            $unmatched = DB::table('tmp_sls_geo')
                ->leftJoin('sls', function ($join) use ($period): void {
                    $join->on('sls.idsubsls', '=', 'tmp_sls_geo.idsls');
                    if ($period !== null) {
                        $join->where('sls.period', '=', $period);
                    }
                })
                ->whereNull('sls.id')
                ->count();
        });

        $this->line('Baris sls ter-update : '.number_format($imported, 0, ',', '.'));
        $this->line('idsls tak cocok      : '.number_format($unmatched, 0, ',', '.'));
        if ($skipped > 0) {
            $this->warn('Fitur dilewati (tanpa idsls / geometri non-poligon): '.number_format($skipped, 0, ',', '.'));
        }
        $this->info('Selesai.');

        return self::SUCCESS;
    }

    private function defaultPath(): string
    {
        return base_path('../../data/poligon sls/3. kabupaten/sls_3509_Clean_final_fix.geojson');
    }
}
