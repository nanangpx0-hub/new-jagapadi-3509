<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\District;
use App\Models\Sls;
use App\Models\Village;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DistrictController extends Controller
{
    /**
     * Ringkasan cakupan master wilayah (dihitung dari database, bukan angka tetap):
     * kecamatan, desa/kelurahan, sub-SLS aktif (unit terkecil), dan SLS induk.
     */
    public function summary(): JsonResponse
    {
        $period = Sls::activePeriod();
        $sls = Sls::query()->aktif()->when($period !== null, fn ($q) => $q->where('period', $period));
        $mfdPeriod = Schema::hasColumn('districts', 'mfd_period')
            ? (District::whereNotNull('mfd_period')->max('mfd_period') ?: config('bps.mfd.period', '2026_1'))
            : config('bps.mfd.period', '2026_1');

        return response()->json([
            'status' => 'ok',
            'data' => [
                'total_districts' => District::count(),
                'total_villages' => Village::count(),
                'total_sls' => (clone $sls)->count(),
                'total_sls_induk' => (clone $sls)->distinct()->count('idsls'),
                'period' => $period,
                'mfd_period' => (string) $mfdPeriod,
            ],
        ]);
    }

    /**
     * Menampilkan daftar 31 kecamatan di Kabupaten Jember beserta koordinat dan jumlah desa.
     */
    public function index(): JsonResponse
    {
        $districts = District::withCount('villages')
            ->orderBy('code')
            ->get();

        return response()->json([
            'status' => 'ok',
            'data' => $districts,
        ]);
    }

    /**
     * Menampilkan daftar desa di bawah kecamatan tertentu.
     */
    public function villages(District $district): JsonResponse
    {
        $villages = $district->villages()
            ->orderBy('code')
            ->get();

        return response()->json([
            'status' => 'ok',
            'district' => [
                'id' => $district->id,
                'code' => $district->code,
                'name' => $district->name,
            ],
            'data' => $villages,
        ]);
    }

    /**
     * Reverse-locate wilayah (kecamatan, desa, SLS) terdekat dari titik GPS.
     * Publik/referensi form — tidak memerlukan autentikasi.
     *
     * P1-8: pada PostgreSQL/PostGIS pencarian dilakukan di database
     * (ST_Contains + ST_Distance, binding parameter) sehingga hanya baris yang
     * cocok yang diambil; driver lain memakai fallback haversine seperti sebelumnya.
     */
    public function locate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $latitude = (float) $validated['latitude'];
        $longitude = (float) $validated['longitude'];

        $postgis = DB::connection()->getDriverName() === 'pgsql';

        $nearestVillage = $postgis
            ? $this->locateVillagePostgis($longitude, $latitude)
            : $this->locateVillageHaversine($longitude, $latitude);

        if ($nearestVillage === null) {
            return response()->json([
                'status' => 'ok',
                'data' => [
                    'district' => null,
                    'village' => null,
                    'sls' => null,
                    'distance_m' => null,
                ],
            ]);
        }

        $villageDistance = $this->distanceTo($longitude, $latitude, $nearestVillage);

        // P3-3: reverse-geocoding hanya memakai SLS periode aktif.
        $nearestSls = $postgis
            ? $this->locateSlsPostgis($nearestVillage, $longitude, $latitude)
            : $this->locateSlsHaversine($nearestVillage, $longitude, $latitude);

        $slsDistance = $nearestSls !== null
            ? $this->distanceTo($longitude, $latitude, $nearestSls)
            : null;

        $district = District::find($nearestVillage->district_id);

        return response()->json([
            'status' => 'ok',
            'data' => [
                'district' => $district,
                'village' => $nearestVillage,
                'sls' => $nearestSls,
                'distance_m' => $slsDistance ?? $villageDistance,
            ],
        ]);
    }

    /**
     * Desa terdekat via PostGIS: utamakan poligon desa yang memuat titik
     * (ST_Contains, memakai indeks GiST villages_geom_gist), lalu fallback ke
     * desa dengan titik referensi lat/long terdekat yang diurutkan di database.
     */
    private function locateVillagePostgis(float $longitude, float $latitude): ?Village
    {
        $point = 'ST_SetSRID(ST_Point(?, ?), 4326)';

        $contained = Village::query()
            ->whereNotNull('geom')
            ->whereRaw("ST_Contains(geom, {$point})", [$longitude, $latitude])
            ->orderByRaw("ST_Distance(ST_PointOnSurface(geom)::geography, {$point}::geography)", [$longitude, $latitude])
            ->first();

        if ($contained !== null) {
            return $contained;
        }

        return Village::query()
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderByRaw(
                "ST_Distance(ST_SetSRID(ST_Point(longitude, latitude), 4326)::geography, {$point}::geography)",
                [$longitude, $latitude]
            )
            ->first();
    }

    /**
     * SLS terdekat via PostGIS di bawah desa terpilih, hanya periode aktif.
     */
    private function locateSlsPostgis(Village $village, float $longitude, float $latitude): ?Sls
    {
        $point = 'ST_SetSRID(ST_Point(?, ?), 4326)';
        $activePeriod = Sls::activePeriod();

        $contained = Sls::query()
            ->where('village_id', $village->id)
            ->aktif()
            ->when($activePeriod !== null, fn ($q) => $q->where('period', $activePeriod))
            ->whereNotNull('geom')
            ->whereRaw("ST_Contains(geom, {$point})", [$longitude, $latitude])
            ->orderByRaw("ST_Distance(ST_PointOnSurface(geom)::geography, {$point}::geography)", [$longitude, $latitude])
            ->first();

        if ($contained !== null) {
            return $contained;
        }

        return Sls::query()
            ->where('village_id', $village->id)
            ->aktif()
            ->when($activePeriod !== null, fn ($q) => $q->where('period', $activePeriod))
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->orderByRaw(
                "ST_Distance(ST_SetSRID(ST_Point(longitude, latitude), 4326)::geography, {$point}::geography)",
                [$longitude, $latitude]
            )
            ->first();
    }

    /**
     * Fallback driver non-pgsql: perilaku lama (haversine di PHP).
     */
    private function locateVillageHaversine(float $longitude, float $latitude): ?Village
    {
        $nearestVillage = null;
        $nearestDistance = INF;

        foreach (Village::whereNotNull('latitude')->whereNotNull('longitude')->get() as $village) {
            $distance = $this->haversineMeters(
                $longitude,
                $latitude,
                (float) $village->longitude,
                (float) $village->latitude
            );
            if ($distance < $nearestDistance) {
                $nearestDistance = $distance;
                $nearestVillage = $village;
            }
        }

        return $nearestVillage;
    }

    /**
     * Fallback driver non-pgsql: SLS terdekat dengan haversine di PHP.
     */
    private function locateSlsHaversine(Village $village, float $longitude, float $latitude): ?Sls
    {
        $nearestSls = null;
        $slsDistance = null;

        $activePeriod = Sls::activePeriod();
        $slsQuery = Sls::where('village_id', $village->id)->aktif();
        if ($activePeriod !== null) {
            $slsQuery->where('period', $activePeriod);
        }

        foreach ($slsQuery
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get() as $sls) {
            $distance = $this->haversineMeters(
                $longitude,
                $latitude,
                (float) $sls->longitude,
                (float) $sls->latitude
            );
            if ($slsDistance === null || $distance < $slsDistance) {
                $slsDistance = $distance;
                $nearestSls = $sls;
            }
        }

        return $nearestSls;
    }

    private function distanceTo(float $lon, float $lat, Village|Sls $region): ?float
    {
        if ($region->latitude === null || $region->longitude === null) {
            return null;
        }

        return $this->haversineMeters(
            $lon,
            $lat,
            (float) $region->longitude,
            (float) $region->latitude
        );
    }

    private function haversineMeters(float $lon, float $lat, float $refLon, float $refLat): float
    {
        $earth = 6371000.0;
        $dLat = deg2rad($refLat - $lat);
        $dLon = deg2rad($refLon - $lon);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($refLat)) * sin($dLon / 2) ** 2;

        return 2 * $earth * asin(min(1.0, sqrt($a)));
    }
}
