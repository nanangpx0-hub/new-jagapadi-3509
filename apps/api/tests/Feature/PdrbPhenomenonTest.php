<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\Opt;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\ReportPestDetail;
use App\Models\Sls;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PdrbPhenomenonTest extends TestCase
{
    use DatabaseTransactions;

    private function laporan(
        string $commodity,
        string $date,
        string $number,
        array $impacts = [],
        ?User $user = null,
        ?Sls $sls = null,
        float $area = 20,
    ): void {
        $district = District::firstOrFail();
        $report = Report::create([
            'report_type' => 'harvest',
            'user_id' => ($user ?? User::where('email', 'admin@jagapadi.test')->firstOrFail())->id,
            'status' => 'Diverifikasi',
            'report_date' => $date,
            'district_id' => $district->id,
            'sls_id' => $sls?->id,
            'commodity' => $commodity,
            'report_number' => $number,
            'statistical_impacts' => $impacts,
        ]);
        ReportHarvestDetail::create([
            'report_id' => $report->id,
            'commodity' => $commodity,
            'harvest_area_ha' => $area,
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

        $this->assertCount(9, $data['subkategori']);
        $pangan = collect($data['subkategori'])->firstWhere('kode', 'A.1.a');
        $this->assertEquals(100, $pangan['indikator_utama']['nilai']);
        $this->assertSame('KSA', $pangan['indikator_utama']['sumber_nilai']);
        $this->assertEquals(25, $pangan['perubahan']['luas_panen_q_to_q']['persen']);
        $this->assertEquals(100, $pangan['perubahan']['luas_panen_y_on_y']['persen']);
        $this->assertContains('Dampak statistik: luas_panen', $pangan['penyebab']);
        $this->assertContains('LPA-20930715-0001', $pangan['sumber']);

        $perkebunan = collect($data['subkategori'])->firstWhere('kode', 'A.1.c');
        $this->assertEquals(20, $perkebunan['indikator_utama']['nilai']);
        $this->assertSame('laporan', $perkebunan['indikator_utama']['sumber_nilai']);
        $this->assertContains('LPA-20930720-0001', $perkebunan['sumber']);
    }

    public function test_luas_panen_pdrb_menggunakan_hasil_deduplikasi(): void
    {
        $user = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();
        $sls = Sls::firstOrFail();

        // Dua laporan tembakau pada SLS & bulan sama → dedup = 20 ha (bukan 40).
        $this->laporan('tembakau', '2094-07-10', 'LPA-20940710-0001', [], null, $sls);
        $this->laporan('tembakau', '2094-07-20', 'LPA-20940720-0001', [], null, $sls);

        $data = $this->actingAs($user)
            ->getJson('/api/v1/phenomena/pdrb?year=2094&quarter=3')
            ->assertOk()->json('data');
        $perkebunan = collect($data['subkategori'])->firstWhere('kode', 'A.1.c');

        $this->assertEquals(20, $perkebunan['indikator_utama']['nilai']);
        $this->assertEquals(2, $perkebunan['perubahan']['jumlah_laporan_q_to_q']['absolut']);
    }

    public function test_petugas_hanya_melihat_laporan_miliknya_sendiri(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $this->ksa(2096, 7, 100);
        $this->laporan('padi', '2096-07-10', 'LPA-20960710-0001', [], $petugas, null, 5);
        $this->laporan('padi', '2096-07-11', 'LPA-20960711-0001', [], $admin, null, 50);

        $data = $this->actingAs($petugas)
            ->getJson('/api/v1/phenomena/pdrb?year=2096&quarter=3')
            ->assertOk()->json('data');
        $pangan = collect($data['subkategori'])->firstWhere('kode', 'A.1.a');

        $this->assertEquals(5, $pangan['indikator_utama']['nilai']);
        $this->assertSame('laporan', $pangan['indikator_utama']['sumber_nilai']);
        $this->assertSame(['LPA-20960710-0001'], $pangan['sumber']);

        $adminData = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/pdrb?year=2096&quarter=3')
            ->assertOk()->json('data');
        $panganAdmin = collect($adminData['subkategori'])->firstWhere('kode', 'A.1.a');
        $this->assertEquals(100, $panganAdmin['indikator_utama']['nilai']);
        $this->assertSame('KSA', $panganAdmin['indikator_utama']['sumber_nilai']);
    }

    public function test_subkategori_lengkap_kopi_dan_penyebab_rinci(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();

        foreach ([['Berat', 20.0], ['Sedang', 5.0]] as [$kondisi, $luas]) {
            $report = Report::create([
                'report_type' => 'pest', 'user_id' => $admin->id, 'status' => Report::STATUS_VERIFIED,
                'report_date' => '2095-07-15', 'district_id' => $district->id,
                'commodity' => 'tembakau',
            ]);
            ReportPestDetail::create([
                'report_id' => $report->id, 'opt_id' => Opt::firstOrFail()->id,
                'intensity_level' => $kondisi,
                'affected_area_ha' => $luas,
            ]);
        }

        $data = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/pdrb?year=2095&quarter=3')->assertOk()->json('data');

        $perkebunan = collect($data['subkategori'])->firstWhere('kode', 'A.1.c');
        $this->assertContains('tembakau', $perkebunan['komoditas']);
        $this->assertSame('Serangan OPT (Berat)', $perkebunan['penyebab_rinci'][0]['penyebab'] ?? null);

        $tahunan = collect($data['subkategori'])->firstWhere('kode', 'A.1.e');
        $this->assertContains('kopi', $tahunan['komoditas']);

        $peternakan = collect($data['subkategori'])->firstWhere('kode', 'A.1.f');
        $this->assertSame('tidak_tercakup', $peternakan['cakupan']);
        $this->assertNotNull($peternakan['catatan']);
    }

    public function test_produksi_harga_dan_kekuatan_bukti(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();
        $report = Report::create([
            'report_type' => 'harvest', 'user_id' => $admin->id, 'status' => Report::STATUS_VERIFIED,
            'report_date' => '2097-07-15', 'district_id' => $district->id,
            'commodity' => 'padi', 'report_number' => 'LPA-20970715-0001',
        ]);
        ReportHarvestDetail::create([
            'report_id' => $report->id, 'commodity' => 'padi',
            'harvest_area_ha' => 10, 'harvest_volume' => 50, 'volume_unit' => 'ton',
            'productivity_ton_ha' => 5, 'farmer_price_per_kg' => 5000, 'price_quality' => 'GKG',
        ]);

        $data = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/pdrb?year=2097&quarter=3')->assertOk()->json('data');
        $pangan = collect($data['subkategori'])->firstWhere('kode', 'A.1.a');

        // Luas panen 10 ha (tanpa KSA) x produktivitas 5 ton/ha = 50 ton.
        $this->assertEquals(50, $pangan['produksi_estimasi_ton']);
        $this->assertEquals(5000, $pangan['harga_produsen_rata2']);
        $this->assertSame('lemah', $pangan['kekuatan_bukti']['label']);
        $this->assertStringContainsString('bukti lapangan: lemah', $pangan['narasi']);
        $this->assertArrayHasKey('produksi_q_to_q', $pangan['perubahan']);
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
