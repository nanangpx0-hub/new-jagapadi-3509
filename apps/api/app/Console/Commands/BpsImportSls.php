<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Sls;
use App\Models\Village;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Impor master SLS per periode dari JSON (pola SlsSeeder) atau GeoJSON
 * (data/poligon sls/). Pemakaian:
 *   php artisan bps:import-sls database/data/sls.json --period=2026-S1
 *   php artisan bps:import-sls "data/poligon sls" --period=2026-S1
 */
final class BpsImportSls extends Command
{
    protected $signature = 'bps:import-sls {path : Berkas JSON/GeoJSON atau direktori GeoJSON} {--period= : Periode SLS, cth 2026-S1}';

    protected $description = 'Impor master SLS BPS 3509 per periode (versi master SLS).';

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        $period = (string) ($this->option('period') ?: '2026-S1');
        /** @var list<array<string, mixed>> $rows */
        $rows = [];

        if (is_dir($path)) {
            foreach (glob(rtrim($path, '/\\').'/*.geojson') ?: [] as $file) {
                $rows = array_merge($rows, $this->parseGeoJson((string) $file, $period));
            }
        } elseif (is_file($path)) {
            $content = (string) file_get_contents($path);
            $decoded = json_decode($content, true);
            if (! is_array($decoded)) {
                $this->error('Berkas JSON tidak valid.');

                return self::FAILURE;
            }
            if (isset($decoded['features']) && is_array($decoded['features'])) {
                $rows = $this->parseGeoJson($path, $period);
            } else {
                /** @var list<array<string, mixed>> $decoded */
                foreach ($decoded as $row) {
                    $rows[] = $this->normalize($row, $period);
                }
            }
        } else {
            $this->error('Path tidak ditemukan: '.$path);

            return self::FAILURE;
        }

        /** @var array<string, int> $villages */
        $villages = Village::pluck('id', 'code')->all();
        $inserted = 0;
        $updated = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, $villages, &$inserted, &$updated, &$skipped): void {
            foreach ($rows as $row) {
                $villageCode = (string) ($row['village_code'] ?? '');
                $villageId = $villages[$villageCode] ?? null;
                $village = $villageId !== null ? Village::find($villageId) : null;
                $districtId = $village?->district_id;
                if ($villageId === null || $districtId === null || (string) ($row['idsls'] ?? '') === '') {
                    $skipped++;

                    continue;
                }

                $attributes = [
                    'idsls' => (string) $row['idsls'],
                    'period' => (string) $row['period'],
                ];
                $exists = Sls::where($attributes)->exists();
                Sls::updateOrCreate($attributes, [
                    'district_id' => $districtId,
                    'village_id' => $villageId,
                    'code' => (string) ($row['code'] ?? ''),
                    'name' => (string) ($row['name'] ?? ''),
                    'kk' => $row['kk'] ?? null,
                    'muatan' => $row['muatan'] ?? null,
                    'luas' => $row['luas'] ?? null,
                    'latitude' => $row['latitude'] ?? null,
                    'longitude' => $row['longitude'] ?? null,
                    'valid_from' => $row['valid_from'] ?? null,
                    'valid_to' => $row['valid_to'] ?? null,
                ]);
                if ($exists) {
                    $updated++;
                } else {
                    $inserted++;
                }
            }
        });

        $this->info(sprintf('SLS periode %s: %d ditambah, %d diperbarui, %d dilewati.', $period, $inserted, $updated, $skipped));

        return self::SUCCESS;
    }

    /** @return list<array<string, mixed>> */
    private function parseGeoJson(string $file, string $period): array
    {
        /** @var list<array<string, mixed>> $result */
        $result = [];
        try {
            $decoded = json_decode((string) file_get_contents($file), true);
        } catch (Throwable) {
            return $result;
        }
        if (! is_array($decoded) || ! isset($decoded['features']) || ! is_array($decoded['features'])) {
            return $result;
        }
        foreach ($decoded['features'] as $feature) {
            $properties = is_array($feature['properties'] ?? null) ? $feature['properties'] : [];
            $coordinates = $feature['geometry']['coordinates'] ?? null;
            $centroid = $this->centroid($coordinates);
            /** @var array<string, mixed> $row */
            $row = [
                'idsls' => $properties['idsls'] ?? null,
                'code' => $properties['kdsls'] ?? null,
                'name' => $properties['nmsls'] ?? ($properties['nmdesa'] ?? ''),
                'village_code' => $properties['iddesa'] ?? null,
                'kk' => $properties['kk'] ?? null,
                'muatan' => $properties['muatan'] ?? null,
                'luas' => $properties['luas'] ?? null,
                'latitude' => $centroid['lat'],
                'longitude' => $centroid['lon'],
                'period' => $properties['periode'] ?? $period,
            ];
            $result[] = $this->normalize($row, $period);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalize(array $row, string $period): array
    {
        $mappedPeriod = isset($row['periode']) && is_string($row['periode']) && $row['periode'] !== ''
            ? str_replace('_', '-S', $row['periode'])
            : $period;
        $row['period'] = $mappedPeriod;
        $row['village_code'] = $row['village_code'] ?? ($row['desa_code'] ?? '');

        return $row;
    }

    /** @return array{lat: float|null, lon: float|null} */
    private function centroid(mixed $coordinates): array
    {
        $points = $this->flattenCoordinates($coordinates);
        if ($points === []) {
            return ['lat' => null, 'lon' => null];
        }
        $lon = array_sum(array_column($points, 0)) / count($points);
        $lat = array_sum(array_column($points, 1)) / count($points);

        return ['lat' => round($lat, 7), 'lon' => round($lon, 7)];
    }

    /** @return list<array{0: float, 1: float}> */
    private function flattenCoordinates(mixed $coordinates): array
    {
        if (! is_array($coordinates)) {
            return [];
        }
        $first = $coordinates[0] ?? null;
        if (is_array($first) && is_numeric($first[0] ?? null) && is_numeric($first[1] ?? null)) {
            if (count($coordinates) > 2) {
                /** @var list<array{0: float, 1: float}> $points */
                $points = [];
                foreach (array_slice($coordinates, 0, -1) as $point) {
                    if (is_array($point) && is_numeric($point[0] ?? null) && is_numeric($point[1] ?? null)) {
                        $points[] = [(float) $point[0], (float) $point[1]];
                    }
                }

                return $points;
            }

            return [];
        }
        /** @var list<array{0: float, 1: float}> $points */
        $points = [];
        foreach ($coordinates as $child) {
            $points = array_merge($points, $this->flattenCoordinates($child));
        }

        return $points;
    }
}
