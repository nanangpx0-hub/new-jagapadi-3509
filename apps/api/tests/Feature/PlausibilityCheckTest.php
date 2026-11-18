<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Sls;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class PlausibilityCheckTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, mixed> */
    private function base(string $type, array $detail): array
    {
        return [
            'report_type' => $type,
            'action' => 'submit',
            'report_date' => '2026-11-04',
            'district_id' => District::firstOrFail()->id,
            'commodity' => 'padi',
            'photos' => [UploadedFile::fake()->image('bukti.jpg', 800, 600)],
            $type.'_detail' => $detail,
        ];
    }

    private function petugas(): User
    {
        return User::where('email', 'petugas@jagapadi.test')->firstOrFail();
    }

    private function kodeFlag(TestResponse $response): array
    {
        return array_column($response->json('data.quality_flags') ?? [], 'kode');
    }

    public function test_produktivitas_di_luar_rentang_ditandai_tidak_memblokir(): void
    {
        Storage::fake('public');
        $response = $this->actingAs($this->petugas())->postJson('/api/reports', $this->base('harvest', [
            'commodity' => 'padi',
            'harvest_area_ha' => 1,
            'harvest_volume' => 20,
            'volume_unit' => 'ton',
            'yield_type' => 'GKG',
            'measurement_method' => 'timbang',
        ]));

        $response->assertCreated()->assertJsonPath('data.status', 'Submitted');
        $this->assertContains('produktivitas_di_luar_kewajaran', $this->kodeFlag($response));
    }

    public function test_cek_kewajaran_memakai_hasil_ubinan_gkg(): void
    {
        Storage::fake('public');
        $response = $this->actingAs($this->petugas())->postJson('/api/reports', $this->base('harvest', [
            'commodity' => 'padi',
            'harvest_area_ha' => 1,
            'harvest_volume' => 0,
            'volume_unit' => 'ton',
            'yield_type' => 'GKG',
            'measurement_method' => 'ubinan_2_5x2_5',
            'plot_weight_kg' => 200, // 200 / 6,25 × 100 = 3.200 ku/ha = 320 ton/ha GKG
        ]));

        $response->assertCreated();
        $this->assertContains('produktivitas_di_luar_kewajaran', $this->kodeFlag($response));
        $flag = collect($response->json('data.quality_flags'))->firstWhere('kode', 'produktivitas_di_luar_kewajaran');
        $this->assertStringContainsString('GKG (hasil Ubinan)', $flag['pesan']);
        $this->assertEquals(320, $flag['nilai']);
    }

    public function test_harga_di_luar_rentang_hpp_ditandai(): void
    {
        Storage::fake('public');
        $response = $this->actingAs($this->petugas())->postJson('/api/reports', $this->base('harvest', [
            'commodity' => 'padi',
            'harvest_area_ha' => 1,
            'harvest_volume' => 1,
            'volume_unit' => 'ton',
            'yield_type' => 'GKP',
            'measurement_method' => 'timbang',
            'farmer_price_per_kg' => 100000,
        ]));

        $response->assertCreated();
        $this->assertContains('harga_di_luar_hpp', $this->kodeFlag($response));
    }

    public function test_luas_melebihi_sls_ditandai(): void
    {
        Storage::fake('public');
        $sls = Sls::whereNotNull('luas')->firstOrFail();
        $payload = $this->base('weather', [
            'weather_condition' => 'Banjir',
            'impacted_area_ha' => 10000,
        ]);
        $payload['sls_id'] = $sls->id;
        $payload['district_id'] = $sls->district_id;

        $response = $this->actingAs($this->petugas())->postJson('/api/reports', $payload);

        $response->assertCreated();
        $this->assertContains('luas_melebihi_sls', $this->kodeFlag($response));
    }

    public function test_laporan_wajar_tidak_memiliki_flag(): void
    {
        Storage::fake('public');
        $response = $this->actingAs($this->petugas())->postJson('/api/reports', $this->base('harvest', [
            'commodity' => 'padi',
            'harvest_area_ha' => 1,
            'harvest_volume' => 5,
            'volume_unit' => 'ton',
            'yield_type' => 'GKG',
            'measurement_method' => 'timbang',
            'farmer_price_per_kg' => 5000,
        ]));

        $response->assertCreated();
        $this->assertSame([], $response->json('data.quality_flags'));
    }

    public function test_filter_has_quality_flags(): void
    {
        Storage::fake('public');
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $berflag = $this->actingAs($this->petugas())->postJson('/api/reports', $this->base('harvest', [
            'commodity' => 'padi', 'harvest_area_ha' => 1, 'harvest_volume' => 20,
            'volume_unit' => 'ton', 'yield_type' => 'GKG', 'measurement_method' => 'timbang',
        ]))->assertCreated()->json('data.id');
        $bersih = $this->actingAs($this->petugas())->postJson('/api/reports', $this->base('harvest', [
            'commodity' => 'padi', 'harvest_area_ha' => 1, 'harvest_volume' => 5,
            'volume_unit' => 'ton', 'yield_type' => 'GKG', 'measurement_method' => 'timbang',
        ]))->assertCreated()->json('data.id');

        $data = $this->actingAs($admin)->getJson('/api/reports?has_quality_flags=1')
            ->assertOk()->json('data');
        $ids = array_column($data, 'id');
        $this->assertContains($berflag, $ids);
        $this->assertNotContains($bersih, $ids);
    }
}
