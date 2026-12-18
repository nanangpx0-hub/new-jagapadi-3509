<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Sls;
use App\Models\Village;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Regresi performa endpoint wilayah (P1-8 & P1-9):
 * locate memakai query spasial DB + throttle, pencarian SLS dibatasi per_page.
 */
final class RegionEndpointPerformanceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_locate_di_jember_mengembalikan_struktur_yang_sama(): void
    {
        $response = $this->getJson('/api/regions/locate?latitude=-8.3074&longitude=113.3304')
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $data = $response->json('data');
        $this->assertIsArray($data);

        foreach (['district', 'village', 'sls', 'distance_m'] as $key) {
            $this->assertArrayHasKey($key, $data);
        }

        $this->assertArrayHasKey('id', $data['district']);
        $this->assertArrayHasKey('code', $data['district']);
        $this->assertArrayHasKey('id', $data['village']);
        $this->assertArrayHasKey('code', $data['village']);
        $this->assertArrayHasKey('idsls', $data['sls']);
        $this->assertIsNumeric($data['distance_m']);

        // Bentuk kolom spasial tidak boleh bocor ke respons publik.
        $this->assertArrayNotHasKey('geom', $data['village']);
        $this->assertArrayNotHasKey('centroid', $data['village']);
    }

    public function test_locate_dibatasi_throttle(): void
    {
        $response = $this->getJson('/api/regions/locate?latitude=-8.3074&longitude=113.3304')
            ->assertOk();

        $this->assertSame('60', (string) $response->headers->get('X-RateLimit-Limit'));
        $this->assertNotNull($response->headers->get('X-RateLimit-Remaining'));
    }

    public function test_pencarian_sls_menghormati_per_page(): void
    {
        $district = District::firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();

        for ($i = 1; $i <= 5; $i++) {
            Sls::create([
                'district_id' => $district->id,
                'village_id' => $village->id,
                'idsls' => 'TEST-PERF-SLS-'.$i,
                'code' => '8'.$i.'01',
                'name' => 'RT 0'.$i.' RW 001 DUSUN Perf',
            ]);
        }

        $limited = $this->getJson('/api/villages/'.$village->id.'/sls?search=DUSUN%20Perf&per_page=2')
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $this->assertCount(2, $limited->json('data'));
        $this->assertSame(2, $limited->json('summary.total_sls'));

        // Nilai per_page di atas batas atas dikunci ke 1000 (default 500 untuk dropdown form).
        $clamped = $this->getJson('/api/villages/'.$village->id.'/sls?search=DUSUN%20Perf&per_page=5000')
            ->assertOk();

        $this->assertLessThanOrEqual(1000, count($clamped->json('data')));
        $this->assertSame(5, $clamped->json('summary.total_sls'));
    }

    public function test_pencarian_sls_tetap_toleran_variasi_penulisan(): void
    {
        $district = District::firstOrFail();
        $village = Village::where('district_id', $district->id)->firstOrFail();

        $sls = Sls::create([
            'district_id' => $district->id,
            'village_id' => $village->id,
            'idsls' => 'TEST-PERF-RT-001',
            'code' => '8301',
            'name' => 'RT 001 RW 002 DUSUN Perf Uji',
        ]);

        foreach (['RT 01', 'RT01', 'rt 1', 'RW 2', '001'] as $query) {
            $this->getJson('/api/villages/'.$village->id.'/sls?search='.urlencode($query))
                ->assertOk()
                ->assertJsonFragment(['id' => $sls->id]);
        }
    }
}
