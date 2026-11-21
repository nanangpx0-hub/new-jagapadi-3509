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

        $response->assertHeader('Cache-Control', 'max-age=86400, private');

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
    }
}
