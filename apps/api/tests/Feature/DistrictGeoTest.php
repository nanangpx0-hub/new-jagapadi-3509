<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class DistrictGeoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_district_geo_membutuhkan_autentikasi(): void
    {
        $this->getJson('/api/v1/phenomena/district-geo')->assertUnauthorized();
        $this->getJson('/api/phenomena/district-geo')->assertUnauthorized();
    }

    public function test_district_geo_menghasilkan_31_fitur_dengan_properti_lengkap(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/district-geo')
            ->assertOk();

        // Revalidasi ETag, bukan max-age panjang (cegah peta kosong tersangkut di cache browser).
        $response->assertHeader('Cache-Control', 'no-cache, private');
        $etag = (string) $response->headers->get('ETag');
        $this->assertNotSame('', $etag);

        $data = $response->json();
        $this->assertSame('FeatureCollection', $data['type']);
        $this->assertCount(31, $data['features']);

        $first = $data['features'][0];
        $this->assertSame('Feature', $first['type']);
        $this->assertArrayHasKey('properties', $first);
        $this->assertArrayHasKey('id', $first['properties']);
        $this->assertArrayHasKey('code', $first['properties']);
        $this->assertArrayHasKey('name', $first['properties']);
        $this->assertArrayHasKey('geometry', $first);

        // Peta choropleth butuh poligon nyata untuk seluruh kecamatan.
        foreach ($data['features'] as $feature) {
            // Simplifikasi mengubah MultiPolygon satu-bagian menjadi Polygon; keduanya valid untuk Leaflet.
            $this->assertContains($feature['geometry']['type'] ?? null, ['Polygon', 'MultiPolygon'], 'Geometri kosong: '.$feature['properties']['name']);
        }

        $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/district-geo', ['If-None-Match' => $etag])
            ->assertStatus(304);
    }

    public function test_batas_desa_dan_kecamatan_dibentuk_dari_sls(): void
    {
        $this->artisan('wilayah:batas-dari-sls', ['--dry-run' => true])
            ->expectsOutputToContain('Kecamatan: 31 poligon diperbarui dari 31 total')
            ->expectsOutputToContain('Desa/kelurahan: 248 poligon diperbarui dari 248 total')
            ->assertSuccessful();
    }
}
