<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class SdiMetadataTest extends TestCase
{
    use DatabaseTransactions;

    public function test_endpoint_metadata_sdi_menyediakan_kegiatan_variabel_dan_indikator(): void
    {
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();

        $data = $this->actingAs($viewer)
            ->getJson('/api/v1/reference/metadata')
            ->assertOk()
            ->json('data');

        $this->assertArrayHasKey('nama', $data['kegiatan']);
        $this->assertStringContainsString('Romantik BPS', $data['kegiatan']['rekomendasi']);
        $this->assertNotEmpty($data['variabel']);
        $this->assertNotEmpty($data['indikator']);
        foreach (['definisi', 'konsep', 'satuan', 'periodisitas', 'level', 'sumber'] as $key) {
            $this->assertArrayHasKey($key, $data['variabel'][0]);
            $this->assertArrayHasKey($key, $data['indikator'][0]);
        }
    }

    public function test_metadata_membutuhkan_autentikasi(): void
    {
        $this->getJson('/api/v1/reference/metadata')->assertUnauthorized();
    }
}
