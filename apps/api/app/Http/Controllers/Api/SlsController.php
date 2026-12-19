<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\Sls;
use App\Models\Village;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SlsController extends Controller
{
    /**
     * Daftar SLS (RT/RW/Dusun) di bawah satu desa/kelurahan.
     * Mendukung ?search=<nama/kode> dan ?per_page= (default 500, maks 1000).
     * Default sengaja besar: dropdown SLS form laporan memuat seluruh sub-SLS satu desa
     * (bisa >200 baris) tanpa mengirim per_page.
     *
     * P1-9: filter pencarian dijalankan di query database (ILIKE pada PostgreSQL)
     * dan hasil dibatasi di sisi DB — tidak lagi memuat seluruh baris lalu
     * memfilter di PHP.
     */
    public function byVillage(Request $request, Village $village): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $perPage = min(1000, max(1, (int) $request->query('per_page', 500)));

        // Satu baris = satu sub-SLS aktif (periode aktif, belum dipensiunkan).
        $query = $this->activeScope(Sls::where('village_id', $village->id))->orderBy('idsubsls');

        if ($search !== '') {
            $this->applySearchFilter($query, $search);
        }

        $items = $query->limit($perPage)->get();

        return response()->json([
            'status' => 'ok',
            'data' => $items,
            'summary' => [
                'total_sls' => $items->count(),
                'total_sls_induk' => $items->pluck('idsls')->unique()->count(),
                'total_kk' => (int) $items->sum('kk'),
                'total_muatan' => (int) $items->sum('muatan'),
                'total_luas_ha' => round((float) $items->sum('luas'), 6),
            ],
        ]);
    }

    /**
     * Normalisasi teks pencarian SLS: huruf kecil, leading zero pada nomor
     * RT/RW dihapus, dan pemisah diseragamkan menjadi spasi.
     * Contoh: "RT. 01/RW 002" -> "rt 1 rw 2".
     */
    private static function normalizeSearch(string $value): string
    {
        $value = mb_strtolower($value);
        $value = preg_replace('/([a-z]+)\s*0*(\d+)/', '$1 $2', $value) ?? $value;
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value) ?? $value;

        return trim((string) $value);
    }

    /**
     * Terapkan filter pencarian langsung pada query SLS (P1-9).
     * Driver pgsql memakai ILIKE/normalisasi regexp; driver lain memakai LIKE sederhana.
     *
     * @param  Builder<Sls>  $query
     */
    private function applySearchFilter(Builder $query, string $search): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $this->applySearchFilterPostgres($query, $search);

            return;
        }

        // Fallback driver non-pgsql: pencocokan literal tanpa normalisasi leading zero.
        $needle = '%'.mb_strtolower($search).'%';
        $query->where(static function (Builder $q) use ($needle): void {
            foreach (['name', 'code', 'idsls', 'idsubsls'] as $field) {
                $q->orWhereRaw("lower(coalesce({$field}, '')) LIKE ?", [$needle]);
            }
        });
    }

    /**
     * Pencarian toleran variasi penulisan RT/RW dijalankan di PostgreSQL:
     * "RT 01", "RT 001", "RT01", "rw 2", dan "DUSUN Uji" tetap cocok dengan
     * nama seperti "RT 001 RW 001 DUSUN Bulurejo".
     *
     * @param  Builder<Sls>  $query
     */
    private function applySearchFilterPostgres(Builder $query, string $search): void
    {
        $rawNeedle = '%'.mb_strtolower($search).'%';

        // Angka murni "001" dan "1" harus diperlakukan sama.
        if (preg_match('/^\d+$/', $search) === 1) {
            $numericNeedle = ltrim($search, '0') ?: '0';
            // Ekstrak seluruh angka pada nama, lalu buang leading zero tiap token:
            // "RT 001 RW 002" -> " 1 2 ".
            $digits = "regexp_replace(regexp_replace(coalesce(name, ''), '[^0-9]+', ' ', 'g'), '(^| )0+', '\\1', 'g')";

            $query->where(static function (Builder $q) use ($digits, $numericNeedle, $search): void {
                $q->whereRaw("(' ' || {$digits} || ' ') ILIKE ?", ['% '.$numericNeedle.' %'])
                    ->orWhereRaw(
                        "(CASE WHEN ltrim(coalesce(code, ''), '0') = '' THEN '0' ELSE ltrim(coalesce(code, ''), '0') END) = ?",
                        [$numericNeedle]
                    );

                // Awalan idsls panjang (>= 8 digit) tetap dicocokkan literal.
                if (strlen($search) >= 8) {
                    $q->orWhereRaw("coalesce(idsls, '') ILIKE ?", [$search.'%']);
                }
            });

            return;
        }

        $needle = self::normalizeSearch($search);

        $query->where(static function (Builder $q) use ($needle, $rawNeedle): void {
            foreach (['name', 'code', 'idsls', 'idsubsls'] as $field) {
                $q->orWhereRaw("lower(coalesce({$field}, '')) ILIKE ?", [$rawNeedle]);

                if ($needle !== '') {
                    $q->orWhereRaw(self::normalizedColumnSql($field).' ILIKE ?', ['%'.$needle.'%']);
                }
            }
        });
    }

    /**
     * Ekspresi SQL normalisasi kolom, setara self::normalizeSearch():
     * huruf kecil, leading zero nomor RT/RW dihapus, pemisah jadi spasi.
     */
    private static function normalizedColumnSql(string $column): string
    {
        return "regexp_replace(regexp_replace(lower(coalesce({$column}, '')), '([a-z]+)\\s*0*(\\d+)', '\\1 \\2', 'g'), '[^a-z0-9]+', ' ', 'g')";
    }

    /**
     * Statistik agregat SLS per kecamatan.
     */
    public function statsByDistrict(District $district): JsonResponse
    {
        $base = $this->activeScope(Sls::where('district_id', $district->id));

        return response()->json([
            'status' => 'ok',
            'data' => [
                'district_id' => $district->id,
                'code' => $district->code,
                'name' => $district->name,
                // total_sls = jumlah sub-SLS (unit terkecil Wilkerstat); total_sls_induk = idsls unik.
                'total_sls' => (int) (clone $base)->count(),
                'total_sls_induk' => (int) (clone $base)->distinct()->count('idsls'),
                'total_villages' => (int) (clone $base)->distinct('village_id')->count('village_id'),
                'total_kk' => (int) (clone $base)->sum('kk'),
                'total_muatan' => (int) (clone $base)->sum('muatan'),
                'total_luas_ha' => round((float) (clone $base)->sum('luas'), 6),
            ],
        ]);
    }

    /**
     * Batas poligon SLS (GeoJSON FeatureCollection) di bawah satu desa/kelurahan.
     * Mendukung ?simplify=<derajat> untuk generalisasi geometri (default 0,0001°).
     */
    public function geoByVillage(Request $request, Village $village): JsonResponse
    {
        return $this->geoResponse($request, 'sls.village_id', $village->id);
    }

    /**
     * Batas poligon SLS (GeoJSON FeatureCollection) di bawah satu kecamatan.
     * Mendukung ?simplify=<derajat> untuk generalisasi geometri (default 0,0001°).
     */
    public function geoByDistrict(Request $request, District $district): JsonResponse
    {
        return $this->geoResponse($request, 'sls.district_id', $district->id);
    }

    /**
     * Bangun FeatureCollection batas SLS berfilter. Geometri hanya tersedia
     * pada PostgreSQL/PostGIS; driver lain mengembalikan koleksi kosong.
     */
    private function geoResponse(Request $request, string $column, int $id): JsonResponse
    {
        $simplify = max(0.0, min(0.1, (float) $request->query('simplify', '0.0001')));

        if (DB::connection()->getDriverName() !== 'pgsql') {
            return response()->json([
                'type' => 'FeatureCollection',
                'features' => [],
                'meta' => [
                    'count' => 0,
                    'simplify' => $simplify,
                    'note' => 'Geometri batas SLS hanya tersedia pada PostgreSQL/PostGIS.',
                ],
            ]);
        }

        $query = DB::table('sls')
            ->join('villages', 'villages.id', '=', 'sls.village_id')
            ->join('districts', 'districts.id', '=', 'sls.district_id')
            ->where($column, $id)
            ->whereNotNull('sls.geom');

        // Konsisten dengan P3-3: hanya SLS periode aktif yang ditampilkan (bila tersedia).
        $activePeriod = Sls::activePeriod();
        if ($activePeriod !== null) {
            $query->where('sls.period', $activePeriod);
        }

        $rows = $query
            ->where(static fn ($q) => $q->whereNull('sls.valid_to')->orWhere('sls.valid_to', '>=', now()->toDateString()))
            ->orderBy('sls.idsubsls')
            ->select([
                'sls.idsls',
                'sls.idsubsls',
                'sls.kdsubsls',
                'sls.code',
                'sls.name',
                'sls.kk',
                'sls.muatan',
                'sls.luas',
                'sls.village_id',
                'sls.district_id',
                'villages.name as village_name',
                'districts.name as district_name',
            ])
            ->selectRaw('ST_AsGeoJSON(ST_SimplifyPreserveTopology(sls.geom, ?), 6) as geojson', [$simplify])
            ->get();

        $features = [];
        foreach ($rows as $row) {
            $geometry = json_decode((string) $row->geojson, true);
            if (! is_array($geometry)) {
                continue;
            }
            $features[] = [
                'type' => 'Feature',
                'properties' => [
                    'idsls' => $row->idsls,
                    'idsubsls' => $row->idsubsls,
                    'kdsubsls' => $row->kdsubsls,
                    'code' => $row->code,
                    'name' => $row->name,
                    'kk' => $row->kk !== null ? (int) $row->kk : null,
                    'muatan' => $row->muatan !== null ? (int) $row->muatan : null,
                    'luas' => $row->luas !== null ? (float) $row->luas : null,
                    'village_id' => (int) $row->village_id,
                    'district_id' => (int) $row->district_id,
                    'village_name' => $row->village_name,
                    'district_name' => $row->district_name,
                ],
                'geometry' => $geometry,
            ];
        }

        return response()->json([
            'type' => 'FeatureCollection',
            'features' => $features,
            'meta' => ['count' => count($features), 'simplify' => $simplify],
        ]);
    }

    /**
     * @param  Builder<Sls>  $query
     * @return Builder<Sls>
     */
    private function activeScope(Builder $query): Builder
    {
        $query->aktif();
        $activePeriod = Sls::activePeriod();
        if ($activePeriod !== null) {
            $query->where('period', $activePeriod);
        }

        return $query;
    }
}
