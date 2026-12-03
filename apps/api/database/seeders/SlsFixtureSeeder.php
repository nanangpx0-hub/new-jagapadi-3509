<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\District;
use App\Models\Village;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Fixture wilayah kecil untuk CI & test otomatis — BUKAN data produksi.
 *
 * Memuat 1 SLS per desa/kelurahan (248 baris, 31 kecamatan) dari database/data/sls-fixture.json
 * dengan KK/muatan dummy, memberi tiap SLS poligon kotak sintetis ±0,002° di sekitar titik pusatnya,
 * lalu membentuk batas desa & kecamatan lewat `wilayah:batas-dari-sls`.
 *
 * Data SLS lengkap (database/data/sls.json + geometri) tidak di-commit; lingkungan dev memakai
 * SlsSeeder + sls:import-geometry. Fixture ini hanya mengisi tabel SLS yang masih KOSONG.
 *
 *   php artisan db:seed --class=SlsFixtureSeeder --force
 */
class SlsFixtureSeeder extends Seeder
{
    /** Setengah sisi kotak poligon sintetis (derajat, ±220 m). */
    private const HALF_SIDE_DEG = 0.002;

    public function run(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('SlsFixtureSeeder memerlukan PostgreSQL + PostGIS.');
        }

        if (DB::table('sls')->exists()) {
            $this->command?->warn('Tabel sls sudah berisi data; fixture SLS tidak dimuat.');

            return;
        }

        $path = database_path('data/sls-fixture.json');
        /** @var list<array{idsls:string, idsubsls:string, kdsubsls:string, code:string, name:string, village_code:string, district_code:string, kk:int, muatan:int, luas:float|null, latitude:float, longitude:float}> $rows */
        $rows = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        /** @var array<string, int> $villageMap */
        $villageMap = Village::pluck('id', 'code')->all();
        /** @var array<string, int> $districtMap */
        $districtMap = District::pluck('id', 'code')->all();

        $now = now();
        $batch = [];
        foreach ($rows as $row) {
            $villageId = $villageMap[$row['village_code']] ?? null;
            $districtId = $districtMap[$row['district_code']] ?? null;
            if ($villageId === null || $districtId === null) {
                throw new RuntimeException("Fixture SLS {$row['idsls']} merujuk wilayah yang tidak ada; jalankan DistrictVillageSeeder dulu.");
            }
            $batch[] = [
                'district_id' => $districtId,
                'village_id' => $villageId,
                'idsls' => $row['idsls'],
                'idsubsls' => $row['idsubsls'],
                'kdsubsls' => $row['kdsubsls'],
                'code' => $row['code'],
                'name' => $row['name'],
                'latitude' => $row['latitude'],
                'longitude' => $row['longitude'],
                'kk' => $row['kk'],
                'muatan' => $row['muatan'],
                'luas' => $row['luas'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($batch): void {
            foreach (array_chunk($batch, 200) as $chunk) {
                DB::table('sls')->insert($chunk);
            }

            $point = 'ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)';
            DB::statement(
                "UPDATE sls SET geom = ST_Multi(ST_Expand({$point}, ?)), centroid = {$point}
                 WHERE latitude IS NOT NULL AND longitude IS NOT NULL",
                [self::HALF_SIDE_DEG],
            );
        });

        Artisan::call('wilayah:batas-dari-sls');

        $this->command?->info('Fixture SLS termuat: '.count($batch).' baris; batas desa & kecamatan dibentuk dari fixture.');
    }
}
