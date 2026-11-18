<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class UbinanProductivityTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, mixed> */
    private function payload(array $harvestDetail, string $action = 'draft'): array
    {
        return [
            'report_type' => 'harvest',
            'action' => $action,
            'report_date' => '2026-11-04',
            'district_id' => District::firstOrFail()->id,
            'harvest_detail' => array_merge([
                'commodity' => 'Padi',
                'harvest_area_ha' => 1,
                'harvest_volume' => 1,
                'volume_unit' => 'ton',
            ], $harvestDetail),
        ];
    }

    public function test_ubinan_gkp_dikonversi_ke_gkg(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($petugas)->postJson('/api/reports', $this->payload([
            'yield_type' => 'GKP',
            'measurement_method' => 'ubinan_2_5x2_5',
            'plot_weight_kg' => 100,
        ]));

        $response->assertCreated()
            ->assertJsonPath('data.harvest_detail.plot_size_m2', 6.25)
            ->assertJsonPath('data.harvest_detail.conversion_factor_used', 0.83);
        // 100 / 6,25 × 100 = 1.600 ku/ha × 0,83 = 1.328 ku/ha GKG.
        $this->assertEquals(1328, $response->json('data.harvest_detail.productivity_ku_ha_gkg'));
    }

    public function test_ubinan_gkg_tanpa_konversi(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($petugas)->postJson('/api/reports', $this->payload([
            'yield_type' => 'GKG',
            'measurement_method' => 'ubinan_2_5x2_5',
            'plot_weight_kg' => 100,
            'plot_size_m2' => 6.25,
        ]));

        $response->assertCreated()->assertJsonPath('data.harvest_detail.conversion_factor_used', 1);
        $this->assertEquals(1600, $response->json('data.harvest_detail.productivity_ku_ha_gkg'));
    }

    public function test_taksiran_petani_memakai_volume_per_luas(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($petugas)->postJson('/api/reports', $this->payload([
            'commodity' => 'Jagung',
            'yield_type' => 'pipilan_kering',
            'measurement_method' => 'taksiran_petani',
            'harvest_area_ha' => 1,
            'harvest_volume' => 2,
            'volume_unit' => 'ton',
        ]));

        // 2 ton = 20 kuintal / 1 ha = 20 ku/ha.
        $response->assertCreated();
        $this->assertEquals(20, $response->json('data.harvest_detail.productivity_ku_ha_gkg'));
    }

    public function test_padi_wajib_jenis_hasil_saat_submit(): void
    {
        Storage::fake('public');
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $payload = $this->payload([
            'measurement_method' => 'timbang',
        ], 'submit');
        $payload['photos'] = [UploadedFile::fake()->image('bukti.jpg', 800, 600)];

        $this->actingAs($petugas)->postJson('/api/reports', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('harvest_detail.yield_type');
    }

    public function test_ringkasan_menampilkan_produktivitas_ku_ha_gkg(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $report = Report::create([
            'report_type' => 'harvest', 'user_id' => $admin->id, 'status' => 'Diverifikasi',
            'report_date' => '2096-06-15', 'district_id' => $district->id, 'commodity' => 'padi',
        ]);
        ReportHarvestDetail::create([
            'report_id' => $report->id, 'commodity' => 'padi', 'harvest_area_ha' => 1,
            'harvest_volume' => 1, 'volume_unit' => 'ton', 'productivity_ku_ha_gkg' => 1328,
        ]);

        $data = $this->actingAs($admin)->getJson('/api/phenomena/summary?year=2096')->assertOk()->json('data');
        $this->assertEquals(1328, $data['regency']['avg_productivity_ku_ha_gkg']);
        $this->assertStringContainsString('ku/ha GKG', end($data['narratives'])['narrative']);
    }
}
