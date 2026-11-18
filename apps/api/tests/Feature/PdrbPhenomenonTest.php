<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PdrbPhenomenonTest extends TestCase
{
    use DatabaseTransactions;

    private function laporan(string $commodity, string $date, string $number, array $impacts = []): void
    {
        $report = Report::create([
            'report_type' => 'harvest',
            'user_id' => User::where('email', 'admin@jagapadi.test')->firstOrFail()->id,
            'status' => 'Diverifikasi',
            'report_date' => $date,
            'district_id' => District::firstOrFail()->id,
            'commodity' => $commodity,
            'report_number' => $number,
            'statistical_impacts' => $impacts,
        ]);
        ReportHarvestDetail::create([
            'report_id' => $report->id,
            'commodity' => $commodity,
            'harvest_area_ha' => 20,
            'harvest_volume' => 100,
            'volume_unit' => 'ton',
        ]);
    }

    private function ksa(int $year, int $month, float $harvest): void
    {
        KsaMonthly::create([
            'district_id' => District::firstOrFail()->id,
            'year' => $year, 'month' => $month, 'commodity' => 'padi',
            'harvest_area_ha' => $harvest,
            'source' => 'impor_bps', 'release_status' => 'tetap',
        ]);
    }

    public function test_template_pdrb_memiliki_tiga_subkategori_dan_perubahan(): void
    {
        $user = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();

        $this->ksa(2093, 7, 100);
        $this->ksa(2093, 4, 80);
        $this->ksa(2092, 7, 50);
        $this->laporan('padi', '2093-07-15', 'LPA-20930715-0001', ['luas_panen', 'harga_petani']);
        $this->laporan('tembakau', '2093-07-20', 'LPA-20930720-0001');

        $data = $this->actingAs($user)
            ->getJson('/api/v1/phenomena/pdrb?year=2093&quarter=3')
            ->assertOk()->json('data');

        $this->assertCount(3, $data['subkategori']);
        $pangan = collect($data['subkategori'])->firstWhere('kode', 'tanaman_pangan');
        $this->assertEquals(100, $pangan['indikator_utama']['nilai']);
        $this->assertSame('KSA', $pangan['indikator_utama']['sumber_nilai']);
        $this->assertEquals(25, $pangan['perubahan']['luas_panen_q_to_q']['persen']);
        $this->assertEquals(100, $pangan['perubahan']['luas_panen_y_on_y']['persen']);
        $this->assertContains('Dampak statistik: luas_panen', $pangan['penyebab']);
        $this->assertContains('LPA-20930715-0001', $pangan['sumber']);

        $perkebunan = collect($data['subkategori'])->firstWhere('kode', 'perkebunan');
        $this->assertEquals(20, $perkebunan['indikator_utama']['nilai']);
        $this->assertSame('laporan', $perkebunan['indikator_utama']['sumber_nilai']);
        $this->assertContains('LPA-20930720-0001', $perkebunan['sumber']);
    }

    public function test_validasi_tahun_dan_triwulan(): void
    {
        $user = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();

        $this->actingAs($user)->getJson('/api/v1/phenomena/pdrb?year=2093')
            ->assertUnprocessable()->assertJsonValidationErrors('quarter');
        $this->actingAs($user)->getJson('/api/v1/phenomena/pdrb?year=2093&quarter=5')
            ->assertUnprocessable()->assertJsonValidationErrors('quarter');
    }
}
