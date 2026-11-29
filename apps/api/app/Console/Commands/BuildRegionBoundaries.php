<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Sls;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Bentuk poligon batas DESA dan KECAMATAN dari gabungan (dissolve) poligon sub-SLS aktif.
 *
 * Induk ditentukan oleh kode BPS (sls.village_id / sls.district_id yang konsisten dengan
 * awalan idsls), bukan nama. Celah digitasi antar-SLS yang lebih kecil dari --min-hole-m2
 * ditutup; lubang yang lebih besar (mis. enklave desa/kecamatan lain) dipertahankan.
 *
 *   php artisan wilayah:batas-dari-sls --dry-run
 *   php artisan wilayah:batas-dari-sls
 */
final class BuildRegionBoundaries extends Command
{
    protected $signature = 'wilayah:batas-dari-sls
        {--min-hole-m2=1000 : Lubang lebih kecil dari ini (m²) dianggap celah digitasi dan ditutup}
        {--dry-run : Hitung hasil tanpa menyimpan}';

    protected $description = 'Bentuk batas desa & kecamatan (PostGIS) dari gabungan poligon sub-SLS aktif.';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->error('Perintah ini memerlukan PostgreSQL dengan PostGIS.');

            return self::FAILURE;
        }

        $minHole = max(0.0, (float) $this->option('min-hole-m2'));
        $dryRun = (bool) $this->option('dry-run');

        DB::beginTransaction();
        try {
            $stats = [];
            foreach (['villages' => 'village_id', 'districts' => 'district_id'] as $table => $key) {
                $stats[$table] = $this->build($table, $key, $minHole);
            }
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Dibatalkan: '.$e->getMessage());

            return self::FAILURE;
        }

        foreach ($stats as $table => $s) {
            $this->line(sprintf(
                '%s%s: %d poligon diperbarui dari %d total, %d celah < %s m² ditutup, %d lubang dipertahankan, %s km².',
                $dryRun ? '[DRY-RUN] ' : '',
                $table === 'villages' ? 'Desa/kelurahan' : 'Kecamatan',
                $s['updated'], $s['total'], $s['filled'], number_format($minHole, 0, ',', '.'), $s['kept'],
                number_format($s['km2'], 1, ',', '.'),
            ));
        }

        return self::SUCCESS;
    }

    /** @return array{updated: int, total: int, filled: int, kept: int, km2: float} */
    private function build(string $table, string $key, float $minHole): array
    {
        $activePeriod = Sls::activePeriod();
        $periodClause = $activePeriod !== null ? ' AND period = :active_period' : '';
        $holeArea = 'ST_Area(ST_MakePolygon(ST_InteriorRingN(pg, i))::geography)';
        $cte = <<<SQL
            WITH u AS (
                SELECT {$key} AS gid,
                       ST_Multi(ST_CollectionExtract(ST_MakeValid(ST_Union(geom, 0.0000001)), 3)) AS g
                FROM sls
                WHERE geom IS NOT NULL AND (valid_to IS NULL OR valid_to >= CURRENT_DATE){$periodClause}
                GROUP BY {$key}
            ),
            p AS (SELECT gid, (ST_Dump(g)).geom AS pg FROM u),
            f AS (
                SELECT gid,
                       ST_MakePolygon(ST_ExteriorRing(pg), ARRAY(
                           SELECT ST_InteriorRingN(pg, i) FROM generate_series(1, ST_NumInteriorRings(pg)) i
                           WHERE {$holeArea} >= :min_hole
                       )) AS fp,
                       (SELECT count(*) FROM generate_series(1, ST_NumInteriorRings(pg)) i WHERE {$holeArea} < :min_hole2) AS filled,
                       (SELECT count(*) FROM generate_series(1, ST_NumInteriorRings(pg)) i WHERE {$holeArea} >= :min_hole3) AS kept
                FROM p
            ),
            r AS (
                SELECT gid, ST_Multi(ST_MakeValid(ST_Collect(fp))) AS geom, sum(filled) AS filled, sum(kept) AS kept
                FROM f GROUP BY gid
            )
        SQL;
        $bind = ['min_hole' => $minHole, 'min_hole2' => $minHole, 'min_hole3' => $minHole];
        if ($activePeriod !== null) {
            $bind['active_period'] = $activePeriod;
        }

        $summary = DB::selectOne(
            $cte.' SELECT count(*) AS n, coalesce(sum(filled), 0) AS filled, coalesce(sum(kept), 0) AS kept,
                   coalesce(sum(ST_Area(geom::geography)), 0) / 1e6 AS km2 FROM r',
            $bind
        );

        $updated = DB::update(
            $cte." UPDATE {$table} t SET geom = ST_Multi(ST_CollectionExtract(r.geom, 3)),
                   centroid = ST_PointOnSurface(r.geom), updated_at = now()
                   FROM r WHERE t.id = r.gid",
            $bind
        );

        return [
            'updated' => $updated,
            'total' => (int) DB::table($table)->count(),
            'filled' => (int) $summary->filled,
            'kept' => (int) $summary->kept,
            'km2' => (float) $summary->km2,
        ];
    }
}
