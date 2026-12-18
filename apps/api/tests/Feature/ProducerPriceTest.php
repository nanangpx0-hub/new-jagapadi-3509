<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class ProducerPriceTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array<string, mixed> */
    private function panen(User $user, District $district, string $quality, float $price, float $volumeKg): array
    {
        $report = Report::create([
            'report_type' => 'harvest', 'user_id' => $user->id, 'status' => 'Diverifikasi',
            'report_date' => '2089-06-15', 'district_id' => $district->id, 'commodity' => 'padi',
        ]);
        ReportHarvestDetail::create([
            'report_id' => $report->id, 'commodity' => 'padi', 'harvest_area_ha' => 1,
            'harvest_volume' => $volumeKg, 'volume_unit' => 'kg',
            'farmer_price_per_kg' => $price, 'price_quality' => $quality, 'buyer_type' => 'Bulog',
        ]);

        return ['report' => $report];
    }

    public function test_harga_tertimbang_per_kualitas_dibanding_hpp(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $this->panen($admin, $district, 'GKP', 4000, 1000);
        $this->panen($admin, $district, 'GKP', 5000, 9000);
        $this->panen($admin, $district, 'GKG', 6000, 1000);

        $data = $this->actingAs($admin)->getJson('/api/phenomena/summary?year=2089')->assertOk()->json('data');
        $harga = $data['harga_produsen'];
        $gkp = collect($harga['per_kualitas'])->firstWhere('kualitas', 'GKP');
        $gkg = collect($harga['per_kualitas'])->firstWhere('kualitas', 'GKG');

        $this->assertEquals(4900, $gkp['harga_rata_tertimbang']);
        $this->assertEquals(10000, $gkp['volume_kg']);
        $this->assertEquals(4600, $gkp['hpp']);
        $this->assertEquals(300, $gkp['selisih']);
        $this->assertEquals(6000, $gkg['harga_rata_tertimbang']);
        $this->assertEquals(5300, $gkg['hpp']);
        $this->assertEquals(4600, $harga['hpp_gabah_gkp']);
    }

    public function test_validasi_kualitas_harga_dan_pembeli(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $payload = [
            'report_type' => 'harvest',
            'action' => 'draft',
            'report_date' => '2026-11-04',
            'district_id' => District::firstOrFail()->id,
            'harvest_detail' => [
                'commodity' => 'padi', 'harvest_area_ha' => 1,
                'harvest_volume' => 1, 'volume_unit' => 'ton',
                'price_quality' => 'GKP', 'buyer_type' => 'pedagang_asing',
            ],
        ];

        $this->actingAs($petugas)->postJson('/api/reports', $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('harvest_detail.buyer_type');

        $payload['harvest_detail']['buyer_type'] = 'Bulog';
        $response = $this->actingAs($petugas)->postJson('/api/reports', $payload)->assertCreated();
        $this->assertSame('GKP', $response->json('data.harvest_detail.price_quality'));
        $this->assertSame('Bulog', $response->json('data.harvest_detail.buyer_type'));
    }
}
