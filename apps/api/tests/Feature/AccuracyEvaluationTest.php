<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BpsRelease;
use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class AccuracyEvaluationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_impor_rilis_bps_dan_perbandingan_akurasi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();

        foreach ([1, 2, 3] as $month) {
            KsaMonthly::create([
                'district_id' => $district->id, 'year' => 2088, 'month' => $month, 'commodity' => 'padi',
                'harvest_area_ha' => 300, 'source' => 'impor_bps', 'release_status' => 'tetap',
            ]);
        }

        $csv = "indikator,komoditas,tahun,periode,nilai,status,sumber\n"
            ."luas_panen_ha,padi,2088,Q1,1000,ARAM,BPS 3509\n"
            ."luas_panen_ha,padi,2088,Q2,900,SALAH,BPS 3509\n";
        $file = UploadedFile::fake()->createWithContent('rilis.csv', $csv);

        $this->actingAs($admin)->post('/api/v1/reference/bps-releases/import', ['file' => $file])
            ->assertOk()
            ->assertJsonPath('data.inserted', 1)
            ->assertJsonPath('data.rejected.0.baris', 3);

        $data = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/accuracy?year=2088&indicator=luas_panen_ha')
            ->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertEquals(900, $data[0]['nilai_internal']);
        $this->assertEquals(1000, $data[0]['nilai_bps']);
        $this->assertEquals(100, $data[0]['selisih_abs']);
        $this->assertEquals(-10, $data[0]['selisih_persen']);
        $this->assertSame('ARAM', $data[0]['status']);
    }

    public function test_akurasi_dapat_difilter_per_komoditas(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        BpsRelease::create([
            'indicator' => 'luas_panen_ha', 'commodity' => 'padi', 'year' => 2087,
            'period' => 'Q1', 'value' => 100, 'status' => 'ATAP',
        ]);
        BpsRelease::create([
            'indicator' => 'luas_panen_ha', 'commodity' => 'jagung', 'year' => 2087,
            'period' => 'Q1', 'value' => 50, 'status' => 'ATAP',
        ]);

        $data = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/accuracy?year=2087&commodity=jagung')
            ->assertOk()->json('data');

        $this->assertCount(1, $data);
        $this->assertSame('jagung', $data[0]['komoditas']);
    }
}
