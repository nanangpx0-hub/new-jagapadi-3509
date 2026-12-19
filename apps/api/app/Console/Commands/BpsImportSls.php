<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Sls;
use App\Models\SlsCrosswalk;
use App\Models\Village;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Impor master SLS per periode dari JSON (pola SlsSeeder) atau GeoJSON Wilkerstat.
 * Satu baris tabel `sls` = satu SUB-SLS (kunci: idsubsls + period).
 *
 * Pemakaian:
 *   php artisan bps:import-sls database/data/sls.json --period=2026-S1
 *   php artisan bps:import-sls "D:\...\sls_3509_Clean_final_fix_v3.geojson" --period=2026-S1 --replace --dry-run
 *
 * --replace : sub-SLS periode tsb. yang TIDAK ada di berkas dipensiunkan (valid_to) bila
 *             dirujuk laporan, atau dihapus bila tidak; perubahan dicatat di sls_crosswalk.
 * --dry-run : hitung dampak tanpa menyimpan (transaksi di-rollback).
 */
final class BpsImportSls extends Command
{
    protected $signature = 'bps:import-sls
        {path : Berkas JSON/GeoJSON atau direktori GeoJSON}
        {--period= : Periode SLS, cth 2026-S1}
        {--replace : Pensiunkan/hapus sub-SLS periode ini yang tidak ada di berkas}
        {--dry-run : Tampilkan dampak tanpa menyimpan}';

    protected $description = 'Impor master SLS BPS 3509 per periode (unit: sub-SLS, termasuk poligon).';

    private const CHUNK = 500;

    public function handle(): int
    {
        $path = (string) $this->argument('path');
        $period = (string) ($this->option('period') ?: '2026-S1');
        $replace = (bool) $this->option('replace');
        $dryRun = (bool) $this->option('dry-run');

        $rows = $this->readRows($path, $period);
        if ($rows === null) {
            return self::FAILURE;
        }

        // Peta desa: kode 10 digit -> [id, district_id] (satu kueri, bukan per baris).
        /** @var array<string, array{0: int, 1: int}> $villages */
        $villages = Village::query()->get(['id', 'code', 'district_id'])
            ->mapWithKeys(fn (Village $v): array => [(string) $v->code => [(int) $v->id, (int) $v->district_id]])
            ->all();

        $now = now();
        /** @var array<string, array<string, mixed>> $records idsubsls => kolom */
        $records = [];
        /** @var array<string, string> $geometries idsubsls => GeoJSON geometry */
        $geometries = [];
        $skipped = 0;
        $duplicates = 0;
        foreach ($rows as $row) {
            $idsls = trim((string) ($row['idsls'] ?? ''));
            [$villageId, $districtId] = $villages[(string) ($row['village_code'] ?? '')] ?? [null, null];
            if ($idsls === '' || $villageId === null) {
                $skipped++;

                continue;
            }
            $kdsubsls = str_pad((string) ($row['kdsubsls'] ?? '00'), 2, '0', STR_PAD_LEFT);
            $idsubsls = trim((string) ($row['idsubsls'] ?? '')) ?: $idsls.$kdsubsls;
            if (isset($records[$idsubsls])) {
                $duplicates++;

                continue;
            }
            $records[$idsubsls] = [
                'idsls' => $idsls,
                'idsubsls' => $idsubsls,
                'kdsubsls' => $kdsubsls,
                'period' => (string) $row['period'],
                'district_id' => $districtId,
                'village_id' => $villageId,
                'code' => (string) ($row['code'] ?? ''),
                'name' => self::cleanName((string) ($row['name'] ?? '')),
                'kk' => self::intOrNull($row['kk'] ?? null),
                'muatan' => self::intOrNull($row['muatan'] ?? null),
                'luas' => is_numeric($row['luas'] ?? null) ? (float) $row['luas'] : null,
                'latitude' => $row['latitude'] ?? null,
                'longitude' => $row['longitude'] ?? null,
                'valid_from' => $row['valid_from'] ?? null,
                'valid_to' => $row['valid_to'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (isset($row['geometry']) && is_string($row['geometry'])) {
                $geometries[$idsubsls] = $row['geometry'];
            }
        }

        if ($records === []) {
            $this->warn('Tidak ada baris SLS valid untuk diimpor.');

            return self::SUCCESS;
        }

        $periods = array_values(array_unique(array_column($records, 'period')));
        /** @var array<string, int> $existing "period|idsubsls" => id */
        $existing = Sls::whereIn('period', $periods)->get(['id', 'idsubsls', 'period'])
            ->mapWithKeys(fn (Sls $s): array => [$s->period.'|'.$s->idsubsls => (int) $s->id])->all();

        $inserted = 0;
        foreach ($records as $record) {
            if (! isset($existing[$record['period'].'|'.$record['idsubsls']])) {
                $inserted++;
            }
        }
        $updated = count($records) - $inserted;
        $geomUpdated = 0;
        $retired = 0;
        $deleted = 0;
        /** @var list<array{0: string, 1: string, 2: string}> $crosswalks */
        $crosswalks = [];

        DB::beginTransaction();
        try {
            $updateColumns = ['idsls', 'kdsubsls', 'district_id', 'village_id', 'code', 'name', 'kk', 'muatan', 'luas',
                'latitude', 'longitude', 'valid_from', 'valid_to', 'updated_at'];
            foreach (array_chunk(array_values($records), self::CHUNK) as $chunk) {
                DB::table('sls')->upsert($chunk, ['idsubsls', 'period'], $updateColumns);
            }

            if ($geometries !== [] && DB::connection()->getDriverName() === 'pgsql') {
                $geomUpdated = $this->importGeometries($geometries, $periods);
            }

            if ($replace) {
                foreach ($periods as $p) {
                    $sourceKeys = array_keys(array_filter($records, fn (array $r): bool => $r['period'] === $p));
                    [$r, $d, $c] = $this->retireMissing($p, $sourceKeys);
                    $retired += $r;
                    $deleted += $d;
                    $crosswalks = array_merge($crosswalks, $c);
                }
            }

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Impor dibatalkan: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%sSLS periode %s: %d ditambah, %d diperbarui, %d poligon, %d dipensiunkan, %d dihapus, %d dilewati%s.',
            $dryRun ? '[DRY-RUN] ' : '',
            implode(',', $periods),
            $inserted, $updated, $geomUpdated, $retired, $deleted, $skipped,
            $duplicates > 0 ? ", {$duplicates} duplikat idsubsls diabaikan" : '',
        ));
        foreach ($crosswalks as [$old, $new, $type]) {
            $this->line("  crosswalk: {$old} -> {$new} ({$type})");
        }
        if (! $dryRun) {
            foreach ($periods as $p) {
                $this->line(sprintf(
                    '  Total aktif %s: %s sub-SLS (%s SLS induk).',
                    $p,
                    number_format(Sls::where('period', $p)->aktif()->count(), 0, ',', '.'),
                    number_format(Sls::where('period', $p)->aktif()->distinct()->count('idsls'), 0, ',', '.'),
                ));
            }
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $geometries
     * @param  list<string>  $periods
     */
    private function importGeometries(array $geometries, array $periods): int
    {
        DB::statement('CREATE TEMP TABLE tmp_subsls_geo (idsubsls text PRIMARY KEY, geojson text NOT NULL) ON COMMIT DROP');
        foreach (array_chunk($geometries, self::CHUNK, true) as $chunk) {
            $placeholders = [];
            $bindings = [];
            foreach ($chunk as $id => $geojson) {
                $placeholders[] = '(?, ?)';
                $bindings[] = $id;
                $bindings[] = $geojson;
            }
            DB::insert('INSERT INTO tmp_subsls_geo (idsubsls, geojson) VALUES '.implode(', ', $placeholders), $bindings);
        }

        // ST_MakeValid + ekstraksi poligon: poligon hasil digitasi yang self-intersect tetap termuat.
        $geom = 'ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_Force2D(ST_SetSRID(ST_GeomFromGeoJSON(t.geojson), 4326))), 3))';
        $placeholders = implode(', ', array_fill(0, count($periods), '?'));

        return DB::update(<<<SQL
            UPDATE sls
            SET geom = {$geom}, centroid = ST_Centroid({$geom}), updated_at = now()
            FROM tmp_subsls_geo t
            WHERE sls.idsubsls = t.idsubsls AND sls.period IN ({$placeholders})
        SQL, $periods);
    }

    /**
     * @param  list<string>  $sourceKeys  idsubsls yang ada di berkas
     * @return array{0: int, 1: int, 2: list<array{0: string, 1: string, 2: string}>}
     */
    private function retireMissing(string $period, array $sourceKeys): array
    {
        $keep = array_flip($sourceKeys);
        $stale = Sls::where('period', $period)->aktif()->get(['id', 'idsls', 'idsubsls'])
            ->filter(fn (Sls $s): bool => ! isset($keep[$s->idsubsls]));

        $retired = 0;
        $deleted = 0;
        $crosswalks = [];
        $isPgsql = DB::connection()->getDriverName() === 'pgsql';
        foreach ($stale as $old) {
            // Penerus = sub-SLS berkas ini dengan irisan poligon terbesar.
            $target = null;
            if ($isPgsql) {
                $target = DB::selectOne(<<<'SQL'
                    SELECT n.idsls, n.idsubsls FROM sls o JOIN sls n
                      ON n.period = o.period AND n.id <> o.id AND n.geom && o.geom AND ST_Intersects(n.geom, o.geom)
                    WHERE o.id = ? AND n.idsubsls = ANY(?::text[])
                    ORDER BY ST_Area(ST_Intersection(n.geom, o.geom)) DESC LIMIT 1
                SQL, [$old->id, '{'.implode(',', $sourceKeys).'}']);
            }
            $type = match (true) {
                $target === null => 'penghapusan',
                $target->idsls === $old->idsls => 'pemecahan_sub_sls',
                default => 'penggabungan',
            };
            $new = $target->idsubsls ?? '-';
            SlsCrosswalk::firstOrCreate([
                'old_idsls' => $old->idsubsls, 'old_period' => $period,
                'new_idsls' => $new, 'new_period' => $period,
            ], ['change_type' => $type]);
            $crosswalks[] = [$old->idsubsls, $new, $type];

            if (DB::table('reports')->where('sls_id', $old->id)->exists()) {
                // Dirujuk laporan: jangan hapus, pensiunkan agar riwayat & snapshot tetap utuh.
                Sls::whereKey($old->id)->update(['valid_to' => now()->subDay()->toDateString()]);
                $retired++;
            } else {
                Sls::whereKey($old->id)->delete();
                $deleted++;
            }
        }

        return [$retired, $deleted, $crosswalks];
    }

    /** @return list<array<string, mixed>>|null */
    private function readRows(string $path, string $period): ?array
    {
        if (is_dir($path)) {
            $rows = [];
            foreach (glob(rtrim($path, '/\\').'/*.geojson') ?: [] as $file) {
                $rows = array_merge($rows, $this->parseGeoJson((string) $file, $period));
            }

            return $rows;
        }
        if (! is_file($path)) {
            $this->error('Path tidak ditemukan: '.$path);

            return null;
        }
        $decoded = json_decode((string) file_get_contents($path), true);
        if (! is_array($decoded)) {
            $this->error('Berkas JSON tidak valid.');

            return null;
        }
        if (isset($decoded['features']) && is_array($decoded['features'])) {
            return $this->parseGeoJson($path, $period);
        }

        return array_map(fn (array $row): array => $this->normalize($row, $period), array_values($decoded));
    }

    /** @return list<array<string, mixed>> */
    private function parseGeoJson(string $file, string $period): array
    {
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
            $geometry = $feature['geometry'] ?? null;
            $centroid = $this->centroid($geometry['coordinates'] ?? null);
            $isPolygon = is_array($geometry) && in_array($geometry['type'] ?? null, ['Polygon', 'MultiPolygon'], true);
            $result[] = $this->normalize([
                'idsls' => $properties['idsls'] ?? null,
                'idsubsls' => $properties['idsubsls'] ?? null,
                'kdsubsls' => $properties['kdsubsls'] ?? null,
                'code' => $properties['kdsls'] ?? null,
                'name' => $properties['nmsls'] ?? ($properties['nmdesa'] ?? ''),
                'village_code' => $properties['iddesa'] ?? null,
                'kk' => $properties['kk'] ?? null,
                'muatan' => $properties['muatan'] ?? null,
                'luas' => $properties['luas'] ?? null,
                'latitude' => $centroid['lat'],
                'longitude' => $centroid['lon'],
                'geometry' => $isPolygon ? json_encode($geometry) : null,
            ], $period);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalize(array $row, string $period): array
    {
        $row['period'] = $period;
        $row['village_code'] = $row['village_code'] ?? ($row['desa_code'] ?? '');

        return $row;
    }

    /** Rapikan spasi ganda/tepi dari hasil digitasi (mis. "DUSUN  KRAJAN"). */
    private static function cleanName(string $name): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $name));
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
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
        $points = [];
        foreach ($coordinates as $child) {
            $points = array_merge($points, $this->flattenCoordinates($child));
        }

        return $points;
    }
}
