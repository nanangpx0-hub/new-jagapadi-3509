<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class WeightedAverageTest extends TestCase
{
    use DatabaseTransactions;

    private function buatPanen(
        User $user,
        District $district,
        int $year,
        float $areaHa,
        float $volumeTon,
        float $pricePerKg,
        string $tanggal,
    ): void {
        $report = Report::create([
            'report_type' => 'harvest',
            'user_id' => $user->id,
            'status' => 'Diverifikasi',
            'report_date' => sprintf('%04d-%s', $year, $tanggal),
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        ReportHarvestDetail::create([
            'report_id' => $report->id,
            'commodity' => 'padi',
            'harvest_area_ha' => $areaHa,
            'harvest_volume' => $volumeTon,
            'volume_unit' => 'ton',
            'productivity_ton_ha' => round($volumeTon / $areaHa, 2),
            'farmer_price_per_kg' => $pricePerKg,
        ]);
    }

    public function test_produktivitas_dan_harga_memakai_rata_rata_tertimbang(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        [$districtA, $districtB] = District::orderBy('code')->limit(2)->get()->all();
        $year = 2097;

        // Kecamatan A: rata-rata sederhana 7 ton/ha & Rp5.500; tertimbang 9,4 ton/ha & Rp5.957,45.
        $this->buatPanen($admin, $districtA, $year, 1.0, 4.0, 5000.0, '06-01');
        $this->buatPanen($admin, $districtA, $year, 9.0, 90.0, 6000.0, '06-02');
        // Kecamatan B: rata-rata kabupaten sederhana dari rata-rata kecamatan = 5,7 ton/ha.
        $this->buatPanen($admin, $districtB, $year, 1.0, 2.0, 7000.0, '06-03');

        $data = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year='.$year)
            ->assertOk()
            ->json('data');

        $rowA = collect($data['matrix'])->firstWhere('district_id', $districtA->id);
        $rowB = collect($data['matrix'])->firstWhere('district_id', $districtB->id);

        $this->assertEquals(9.4, $rowA['avg_productivity_ton_ha']);
        $this->assertEquals(5957.45, $rowA['avg_farmer_price_rp']);
        $this->assertEquals(2.0, $rowB['avg_productivity_ton_ha']);

        // Kabupaten dihitung ulang dari mikro: 96 ton / 11 ha = 8,73 (bukan 5,7).
        $this->assertSame(8.73, $data['regency']['avg_productivity_ton_ha']);
        $this->assertSame(5979.17, $data['regency']['avg_farmer_price_rp']);
    }
}
