<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Sls;
use App\Models\Village;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class SlsSearchTest extends TestCase
{
    use DatabaseTransactions;

    public function test_search_menerima_variasi_penulisan_rt_rw(): void
    {
        $district = District::firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();

        $sls = Sls::create([
            'district_id' => $district->id,
            'village_id' => $village->id,
            'idsls' => 'TEST-SLS-001',
            'code' => '9001',
            'name' => 'RT 001 RW 002 DUSUN Uji',
        ]);

        foreach (['RT 01', 'RT01', 'rt 1', 'RW 2', 'RW 02', 'DUSUN Uji'] as $query) {
            $this->getJson('/api/villages/'.$village->id.'/sls?search='.urlencode($query))
                ->assertOk()
                ->assertJsonFragment(['id' => $sls->id]);
        }
    }

    public function test_search_angka_murni_menampilkan_rt_rw_yang_dimaksud_saja(): void
    {
        $district = District::firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();

        $cocok = Sls::create([
            'district_id' => $district->id,
            'village_id' => $village->id,
            'idsls' => 'TEST-SLS-RT001',
            'code' => '9101',
            'name' => 'RT 001 RW 002 DUSUN Uji',
        ]);
        $tidakCocok = Sls::create([
            'district_id' => $district->id,
            'village_id' => $village->id,
            'idsls' => 'TEST-SLS-RT009',
            'code' => '9109',
            'name' => 'RT 009 RW 008 DUSUN Uji',
        ]);

        foreach (['001', '01', '1'] as $query) {
            $this->getJson('/api/villages/'.$village->id.'/sls?search='.urlencode($query))
                ->assertOk()
                ->assertJsonFragment(['id' => $cocok->id])
                ->assertJsonMissing(['id' => $tidakCocok->id]);
        }
    }

    public function test_endpoint_sls_geo_mengembalikan_featurecollection(): void
    {
        $district = District::firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();

        foreach ([
            '/api/districts/'.$district->id.'/sls-geo',
            '/api/villages/'.$village->id.'/sls-geo',
        ] as $url) {
            $response = $this->getJson($url)->assertOk();
            $this->assertSame('FeatureCollection', $response->json('type'));
            $this->assertIsArray($response->json('features'));
            $this->assertArrayHasKey('count', $response->json('meta'));
            $this->assertArrayHasKey('simplify', $response->json('meta'));
        }
    }

    public function test_sls_geo_hanya_mengembalikan_periode_aktif(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Geometri batas SLS hanya tersedia pada PostgreSQL/PostGIS.');
        }

        $district = District::firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();
        $activePeriod = Sls::activePeriod();
        $this->assertNotNull($activePeriod);

        $geometry = json_encode([
            'type' => 'Polygon',
            'coordinates' => [[
                [113.700, -8.100], [113.701, -8.100],
                [113.701, -8.101], [113.700, -8.101], [113.700, -8.100],
            ]],
        ]);
        $this->assertNotFalse($geometry);

        $aktif = Sls::create([
            'district_id' => $district->id, 'village_id' => $village->id,
            'idsls' => 'GEO-AKTIF-'.$activePeriod, 'code' => '9201', 'name' => 'SLS Aktif',
            'period' => $activePeriod,
        ]);
        $lama = Sls::create([
            'district_id' => $district->id, 'village_id' => $village->id,
            'idsls' => 'GEO-LAMA-TEST', 'code' => '9202', 'name' => 'SLS Lama',
            'period' => '2000-S1',
        ]);

        foreach ([$aktif->id, $lama->id] as $id) {
            DB::statement(
                'UPDATE sls SET geom = ST_Multi(ST_Force2D(ST_SetSRID(ST_GeomFromGeoJSON(?), 4326))) WHERE id = ?',
                [$geometry, $id]
            );
        }

        $response = $this->getJson('/api/villages/'.$village->id.'/sls-geo')
            ->assertOk()
            ->assertJsonPath('type', 'FeatureCollection');
        $ids = array_column(array_column($response->json('features'), 'properties'), 'idsls');

        $this->assertContains($aktif->idsls, $ids);
        $this->assertNotContains($lama->idsls, $ids);
    }
}
