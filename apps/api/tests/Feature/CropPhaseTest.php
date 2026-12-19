<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class CropPhaseTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * @return array<string, mixed>
     */
    private function pestDraftPayload(District $district, Opt $opt, string $cropType, ?string $cropPhase): array
    {
        return [
            'report_type' => 'pest',
            'action' => 'draft',
            'report_date' => '2026-11-04',
            'district_id' => $district->id,
            'pest_detail' => [
                'opt_id' => $opt->id,
                'crop_type' => $cropType,
                'crop_phase' => $cropPhase,
            ],
        ];
    }

    public function test_endpoint_mengembalikan_daftar_padi_dan_jagung_berbeda_dan_terurut(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $padiResponse = $this->actingAs($petugas)
            ->getJson('/api/v1/reference/crop-phases?commodity=padi')
            ->assertOk()
            ->json();

        $this->assertSame('ok', $padiResponse['status']);
        $padi = $padiResponse['data'];
        $this->assertSame(
            ['persiapan_lahan', 'vegetatif_1', 'vegetatif_2', 'generatif', 'panen', 'puso'],
            array_column($padi, 'code'),
            'Fase padi harus mengikuti fase KSA'
        );
        $this->assertSame('Vegetatif 1', $padi[1]['label']);

        $jagungResponse = $this->actingAs($petugas)
            ->getJson('/api/v1/reference/crop-phases?commodity=jagung')
            ->assertOk()
            ->json();

        $jagung = $jagungResponse['data'];
        $this->assertSame(array_column($padi, 'code'), array_column($jagung, 'code'), 'Jagung memakai fase KSA yang sama');

        $kedelai = $this->actingAs($petugas)
            ->getJson('/api/v1/reference/crop-phases?commodity=kedelai')
            ->assertOk()
            ->json('data');
        $this->assertContains('pembentukan_polong', array_column($kedelai, 'code'));

        // Cek urutan sort_order menaik
        $padiSortOrders = array_column($padi, 'sort_order');
        $expectedPadi = $padiSortOrders;
        sort($expectedPadi);
        $this->assertSame($expectedPadi, $padiSortOrders);
    }

    public function test_komoditas_tanpa_baris_mengembalikan_daftar_lainnya_dengan_meta_fallback(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($petugas)
            ->getJson('/api/v1/reference/crop-phases?commodity=tembakau')
            ->assertOk()
            ->json();

        $this->assertSame('ok', $response['status']);
        $this->assertSame('tembakau', $response['meta']['commodity']);
        $this->assertTrue($response['meta']['fallback'] ?? false);
        $this->assertCount(3, $response['data']);
        $this->assertSame(['vegetatif', 'generatif', 'panen'], array_column($response['data'], 'code'));
    }

    public function test_submit_laporan_pest_crop_type_padi_fase_ksa_diterima(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $opt = Opt::firstOrFail();

        $payload = $this->pestDraftPayload($district, $opt, 'padi', 'vegetatif_2');

        $this->actingAs($petugas)
            ->postJson('/api/reports', $payload)
            ->assertCreated()
            ->assertJsonPath('data.pest_detail.crop_phase', 'vegetatif_2');
    }

    public function test_submit_crop_type_jagung_crop_phase_anakan_maksimum_ditolak_422(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $opt = Opt::firstOrFail();

        $payload = $this->pestDraftPayload($district, $opt, 'jagung', 'anakan_maksimum');

        $this->actingAs($petugas)
            ->postJson('/api/reports', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pest_detail.crop_phase')
            ->assertJsonFragment([
                'pest_detail.crop_phase' => ['Fase tanaman anakan_maksimum tidak dikenal untuk komoditas jagung.'],
            ]);
    }

    public function test_nilai_lama_crop_phase_generatif_untuk_padi_diterima(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $opt = Opt::firstOrFail();

        foreach (['vegetatif', 'generatif', 'panen'] as $legacyPhase) {
            $payload = $this->pestDraftPayload($district, $opt, 'padi', $legacyPhase);

            $this->actingAs($petugas)
                ->postJson('/api/reports', $payload)
                ->assertCreated()
                ->assertJsonPath('data.pest_detail.crop_phase', $legacyPhase);
        }
    }

    public function test_update_laporan_pest_tanpa_crop_type_memakai_crop_type_tersimpan(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $opt = Opt::firstOrFail();

        // 1. Buat laporan dengan crop_type=jagung
        $createPayload = $this->pestDraftPayload($district, $opt, 'jagung', 'vegetatif_1');
        $createResponse = $this->actingAs($petugas)
            ->postJson('/api/reports', $createPayload)
            ->assertCreated();

        $reportId = $createResponse->json('data.id');

        // 2. Update tanpa crop_type, tapi beri fase kedelai -> harus ditolak karena komoditas tersimpan jagung
        $invalidUpdate = [
            'pest_detail' => [
                'opt_id' => $opt->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1.0,
                'crop_phase' => 'pembentukan_polong',
            ],
        ];

        $this->actingAs($petugas)
            ->putJson("/api/reports/{$reportId}", $invalidUpdate)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pest_detail.crop_phase')
            ->assertJsonFragment([
                'pest_detail.crop_phase' => ['Fase tanaman pembentukan_polong tidak dikenal untuk komoditas jagung.'],
            ]);

        // 3. Update tanpa crop_type, dengan fase KSA jagung (vegetatif_2) -> harus sukses 200
        $validUpdate = [
            'pest_detail' => [
                'opt_id' => $opt->id,
                'intensity_level' => 'Sedang',
                'affected_area_ha' => 1.0,
                'crop_phase' => 'vegetatif_2',
            ],
        ];

        $this->actingAs($petugas)
            ->putJson("/api/reports/{$reportId}", $validUpdate)
            ->assertOk()
            ->assertJsonPath('data.pest_detail.crop_phase', 'vegetatif_2');
    }

    public function test_update_laporan_pest_dengan_konteks_bps_null_diterima(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $opt = Opt::firstOrFail();

        $reportId = $this->actingAs($petugas)
            ->postJson('/api/reports', $this->pestDraftPayload($district, $opt, 'padi', 'vegetatif_2'))
            ->assertCreated()
            ->json('data.id');

        // Form edit laporan hama selalu mengirim konteks BPS sebagai null.
        $this->actingAs($petugas)
            ->putJson("/api/reports/{$reportId}", [
                'commodity' => 'padi',
                'ksa_segment_code' => null,
                'ksa_phase' => null,
                'statistical_impacts' => null,
                'pest_detail' => [
                    'opt_id' => $opt->id,
                    'crop_type' => 'padi',
                    'crop_phase' => 'generatif',
                    'intensity_level' => 'Sedang',
                    'affected_area_ha' => 1.0,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.pest_detail.crop_phase', 'generatif');
    }
}
