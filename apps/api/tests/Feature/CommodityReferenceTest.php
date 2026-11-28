<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class CommodityReferenceTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, mixed> */
    private function payload(string $commodity, ?string $detailCommodity = null): array
    {
        return [
            'report_type' => 'harvest',
            'action' => 'draft',
            'report_date' => '2026-11-04',
            'district_id' => District::firstOrFail()->id,
            'commodity' => $commodity,
            'harvest_detail' => array_filter([
                'commodity' => $detailCommodity,
                'harvest_area_ha' => 1,
                'harvest_volume' => 1,
                'volume_unit' => 'ton',
            ], static fn ($value): bool => $value !== null),
        ];
    }

    public function test_endpoint_komoditas_menampilkan_tabel_referensi(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $data = $this->actingAs($petugas)
            ->getJson('/api/v1/reference/commodities')
            ->assertOk()
            ->json('data');

        $this->assertGreaterThanOrEqual(20, count($data));
        $padi = collect($data)->firstWhere('code', 'padi');
        $this->assertSame('pangan', $padi['group']);
    }

    public function test_komoditas_divalidasi_terhadap_tabel_referensi(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $this->actingAs($petugas)->postJson('/api/reports', $this->payload('komoditas_asing'))
            ->assertUnprocessable()->assertJsonValidationErrors('commodity');

        $this->actingAs($petugas)->postJson('/api/reports', $this->payload('padi'))
            ->assertCreated();
    }

    public function test_detail_panen_diisi_otomatis_dari_komoditas_laporan(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($petugas)->postJson('/api/reports', $this->payload('jagung'));

        $response->assertCreated()
            ->assertJsonPath('data.harvest_detail.commodity', 'jagung');
    }

    public function test_komoditas_detail_panen_harus_konsisten(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $this->actingAs($petugas)->postJson('/api/reports', $this->payload('padi', 'jagung'))
            ->assertUnprocessable()->assertJsonValidationErrors('harvest_detail.commodity');
    }

    public function test_data_lama_yang_tidak_dapat_dipetakan_tetap_tersimpan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $report = Report::create([
            'report_type' => 'harvest', 'user_id' => $admin->id, 'status' => 'Diverifikasi',
            'report_date' => '2026-11-04', 'district_id' => District::firstOrFail()->id,
        ]);
        ReportHarvestDetail::create([
            'report_id' => $report->id, 'commodity' => 'tanaman_eksotis',
            'harvest_area_ha' => 1, 'harvest_volume' => 1, 'volume_unit' => 'ton',
        ]);

        $this->assertDatabaseHas('report_harvest_details', [
            'report_id' => $report->id,
            'commodity' => 'tanaman_eksotis',
        ]);
    }
}
