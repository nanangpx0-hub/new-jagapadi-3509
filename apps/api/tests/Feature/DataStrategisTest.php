<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BpsFieldPhenomenon;
use App\Models\BpsRegionalStat;
use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\ReferenceImport;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\UbinanSample;
use App\Models\User;
use App\Services\PlausibilityCheckService;
use App\Support\BpsRegionCode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

final class DataStrategisTest extends TestCase
{
    use DatabaseTransactions;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $f) {
            if (is_file($f)) {
                @unlink($f);
            }
        }
        parent::tearDown();
    }

    private function writeXlsx(string $prefix, Spreadsheet $ss): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$prefix.'_'.uniqid().'.xlsx';
        (new Xlsx($ss))->save($path);
        $ss->disconnectWorksheets();
        $this->tempFiles[] = $path;

        return $path;
    }

    public function test_impor_atap_dry_run_presedensi_sha256_dan_turunan_akurasi(): void
    {
        $statistisi = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        // Buat fixture S1 (ATAP mini tahun 2091 agar tidak bentrok data nyata)
        $ss = new Spreadsheet;
        $ws1 = $ss->getActiveSheet();
        $ws1->setTitle('luas panen');
        $ws1->fromArray([
            ['Luas Panen Padi'],
            [],
            ['Kab/Kota', 'Jan 91', 'Feb 91', 'Jan-Apr 91', 'Jan-Des 91'],
            ['[3509] Jember', 1000, 1500, 2500, 2500],
            ['[3501] Pacitan', 500, 600, 1100, 1100],
            ['[9999] Tidak Valid', 100, 100, 200, 200],
        ]);
        $ws2 = $ss->createSheet();
        $ws2->setTitle('prod gabah');
        $ws2->fromArray([
            ['Produksi Gabah'],
            [],
            ['Kab/Kota', 'Jan 91', 'Jan-Apr 91', 'Jan-Des 91'],
            ['[3509] Jember', 5000, 12500, 12500],
        ]);
        $atapPath = $this->writeXlsx('TEST_atap', $ss);

        // 1. Dry-run tidak menulis ke DB
        $this->artisan('data-strategis:import', ['jenis' => 'atap-padi', '--file' => $atapPath, '--dry-run' => true])
            ->assertExitCode(0);
        $this->assertDatabaseMissing('bps_regional_stats', ['tahun' => 2091, 'wilayah_kode' => '3509']);

        // 2. Impor nyata + tolak kode wilayah 9999
        $this->artisan('data-strategis:import', ['jenis' => 'atap-padi', '--file' => $atapPath])
            ->assertExitCode(0);

        $this->assertDatabaseHas('bps_regional_stats', [
            'wilayah_kode' => '3509', 'indikator' => 'luas_panen_ha', 'tahun' => 2091,
            'periode_jenis' => 'bulan', 'periode' => 1, 'status_rilis' => 'atap',
        ]);
        $this->assertDatabaseMissing('bps_regional_stats', ['wilayah_kode' => '9999']);

        // Turunan bps_releases untuk Jember SR1 terbentuk
        $this->assertDatabaseHas('bps_releases', [
            'indicator' => 'luas_panen_ha', 'commodity' => 'padi', 'year' => 2091, 'period' => 'SR1', 'status' => 'ATAP',
        ]);
        $this->assertDatabaseHas('bps_releases', [
            'indicator' => 'produktivitas_ton_ha', 'commodity' => 'padi', 'year' => 2091, 'period' => 'SR1', 'status' => 'ATAP',
        ]);

        // Cek Evaluasi Akurasi menghasilkan selisih terhadap KSA lokal
        KsaMonthly::create([
            'district_id' => $district->id, 'year' => 2091, 'month' => 1, 'commodity' => 'padi',
            'harvest_area_ha' => 2000, 'source' => 'impor_bps', 'release_status' => 'tetap',
        ]);
        $acc = $this->actingAs($statistisi)
            ->getJson('/api/v1/analytics/accuracy?year=2091&indicator=luas_panen_ha')
            ->assertOk()->json('data');
        $this->assertCount(1, $acc);
        $this->assertEquals(2000, $acc[0]['nilai_internal']);
        $this->assertEquals(2500, $acc[0]['nilai_bps']);
        $this->assertEquals(-20.0, $acc[0]['selisih_persen']);

        // 3. Impor ulang file sama terdeteksi sha256 (tidak membuat entri reference_imports kedua)
        $sha = (string) hash_file('sha256', $atapPath);
        $this->assertSame(1, ReferenceImport::where('file_sha256', $sha)->count());
        $this->artisan('data-strategis:import', ['jenis' => 'atap-padi', '--file' => $atapPath])
            ->assertExitCode(0);
        $this->assertSame(1, ReferenceImport::where('file_sha256', $sha)->count());

        // 4. Presedensi: KSA sementara/potensi tidak menimpa ATAP (Jan 91), tetapi mengisi bulan baru (Mar 91 sementara & Apr 91 potensi)
        $ss2 = new Spreadsheet;
        $kWs = $ss2->getActiveSheet();
        $kWs->setTitle('Level KABKOT');
        $kWs->fromArray([
            ['Kode Provinsi', 'Nama Provinsi', 'Kode Kab', 'Nama Kabupaten', 'Luas Panen (Hektar)'],
            [null, null, null, null, 'Jan-91', 'Mar-91', 'Apr-91*'],
            ['35', 'JAWA TIMUR', '3509', 'JEMBER', 9999, 1800, 1200],
        ]);
        $ksaPath = $this->writeXlsx('2091.03 KSA Jatim', $ss2);
        $this->artisan('data-strategis:import', ['jenis' => 'ksa-kab', '--file' => $ksaPath])
            ->assertExitCode(0);

        // Jan 91 tetap 1000 (ATAP tidak tertimpa 9999 sementara)
        $jan = BpsRegionalStat::where('wilayah_kode', '3509')->where('indikator', 'luas_panen_ha')
            ->where('tahun', 2091)->where('periode_jenis', 'bulan')->where('periode', 1)->firstOrFail();
        $this->assertEquals(1000.0, $jan->nilai);
        $this->assertSame('atap', $jan->status_rilis);

        // Mar 91 sementara & Apr 91 potensi masuk; viewer tidak boleh melihat keduanya!
        $statRes = $this->actingAs($statistisi)
            ->getJson('/api/v1/reference/bps-stats?wilayah_kode=3509&tahun=2091&periode_jenis=bulan&indikator=luas_panen_ha')
            ->assertOk()->json('data');
        $this->assertCount(4, $statRes); // Jan, Feb (ATAP), Mar (sementara), Apr (potensi)

        $viewerRes = $this->actingAs($viewer)
            ->getJson('/api/v1/reference/bps-stats?wilayah_kode=3509&tahun=2091&periode_jenis=bulan&indikator=luas_panen_ha')
            ->assertOk()->json('data');
        $this->assertCount(2, $viewerRes); // Hanya Jan & Feb (ATAP)

        // 5. Ranking Jatim
        $rank = $this->actingAs($statistisi)
            ->getJson('/api/v1/reference/bps-stats/ranking?indikator=luas_panen_ha&komoditas=padi&tahun=2091&periode_jenis=tahun&periode=0')
            ->assertOk()->json('data');
        $this->assertSame(1, $rank['jember']['rank']);
        $this->assertSame('3509', $rank['jember']['wilayah_kode']);
    }

    public function test_fase_padi_harvest_outlook_dan_ksa_kecamatan_tidak_hapus_simulasi(): void
    {
        $statistisi = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        // Fixture S3 (fase padi) untuk tahun 2092 bulan 1 (2092-01-01)
        $ss = new Spreadsheet;
        foreach (['G' => 3000, 'V2' => 2500, 'V1' => 1800] as $idx => $val) {
            $ws = $idx === 'G' ? $ss->getActiveSheet() : $ss->createSheet();
            $ws->setTitle($idx);
            $ws->fromArray([
                ['Judul Fase'],
                ['Kode Provinsi', 'IdProv Baru', 'Nama Provinsi', 'Kode Kabupaten/Kota', 'IdKab Baru', 'Nama Kabupaten/Kota', '2092-01-01'],
                ['35', '35', 'JAWA TIMUR', '3509', '3509', 'JEMBER', $val],
            ]);
        }
        $fasePath = $this->writeXlsx('TEST_fase', $ss);
        $this->artisan('data-strategis:import', ['jenis' => 'fase-padi', '--file' => $fasePath])->assertExitCode(0);

        $outlook = $this->actingAs($statistisi)
            ->getJson('/api/v1/analytics/harvest-outlook?wilayah_kode=3509')
            ->assertOk();
        $outlook->assertJsonPath('data.wilayah_kode', '3509');
        $this->assertNotEmpty($outlook->json('meta.metode'));

        // KSA kecamatan tidak menghapus simulasi bulan lain
        KsaMonthly::create([
            'district_id' => $district->id, 'year' => 2093, 'month' => 2, 'commodity' => 'padi',
            'harvest_area_ha' => 111, 'source' => 'seeder_simulasi', 'release_status' => 'simulasi',
        ]);

        $ss4 = new Spreadsheet;
        $ws4 = $ss4->getActiveSheet();
        $ws4->setTitle('kecamatan_round');
        $ws4->fromArray([
            ['kodekab', 'kodekec', 'namakec', 'Luas Panen Total', 'Luas Bera', 'Luas Puso'],
            ['3509', $district->code, $district->name, 456.75, 12.5, 1.25],
        ]);
        $s4Path = $this->writeXlsx('2093_01_TEST_ksa_kec', $ss4);
        $this->artisan('data-strategis:import', ['jenis' => 'ksa-kecamatan', '--file' => $s4Path])->assertExitCode(0);

        // Bulan 1 terisi data nyata, bulan 2 simulasi tetap utuh
        $this->assertDatabaseHas('ksa_monthly', [
            'district_id' => $district->id, 'year' => 2093, 'month' => 1, 'source' => 'bps_ksa_kecamatan',
        ]);
        $this->assertDatabaseHas('ksa_monthly', [
            'district_id' => $district->id, 'year' => 2093, 'month' => 2, 'source' => 'seeder_simulasi',
        ]);
    }

    public function test_privasi_ubinan_fenomena_dan_validasi_silang_provitas(): void
    {
        $statistisi = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        // 1. Fixture Ubinan (S6) dengan nama/HP/URL palsu yang WAJIB dibuang
        $ssU = new Spreadsheet;
        $wsU = $ssU->getActiveSheet();
        $wsU->fromArray([
            ['subround', 'prov', 'kab', 'kec', 'des/seg', 'bs/sseg', 'r111', 'url', 'status', 'komoditas', 'bulan_panen', 'r304_latitude', 'r304_longitude', 'r501a', 'r502a', 'r602_label', 'r701', 'prioritas', 'tahun'],
            [1, '35', '09', substr($district->code, 4), '350901099', 'A1', 'TEST_NAMA_PETUGAS', 'https://fasih-sm.bps.go.id/secret', 'APPROVED BY Pengawas', '1 - Padi Sawah', '01-Januari', -8.1234567, 113.6543211, 'TEST_NAMA_PENCACAH', '081200000000', '1 - Plot (2,5m x 2,5m)', 4.0, 'UTAMA', 2094],
        ]);
        $ubinanPath = $this->writeXlsx('raw_ubinan_sr 1 2094', $ssU);
        $this->artisan('data-strategis:import', ['jenis' => 'ubinan', '--file' => $ubinanPath])->assertExitCode(0);

        $sample = UbinanSample::where('tahun', 2094)->firstOrFail();
        $payloadJson = json_encode($sample->raw_payload);
        $this->assertStringNotContainsString('TEST_NAMA', (string) $payloadJson);
        $this->assertStringNotContainsString('081200000000', (string) $payloadJson);
        $this->assertStringNotContainsString('fasih-sm', (string) $payloadJson);
        $this->assertEquals(64.0, $sample->provitas_ku_ha); // 4.0 / 6.25 * 100

        // Viewer: n=1 < min_cell_count -> disupresi!
        $vSummary = $this->actingAs($viewer)
            ->getJson('/api/v1/reference/ubinan?tahun=2094&district_id='.$district->id)
            ->assertOk()->json('data.0');
        $this->assertTrue($vSummary['suppressed']);
        $this->assertNull($vSummary['rata_rata_ku_ha']);

        // Viewer points: koordinat dibulatkan & provitas disupresi untuk grup n < min_cell_count
        $vPoint = $this->actingAs($viewer)
            ->getJson('/api/v1/reference/ubinan/points?tahun=2094&district_id='.$district->id)
            ->assertOk()->json('data.0');
        $this->assertEquals(-8.123, $vPoint['lat']);
        $this->assertNull($vPoint['provitas_ku_ha']);
        $this->assertTrue($vPoint['suppressed']);

        // 2. Fixture Fenomena (S7) dengan nama/HP palsu + baris uji Aaaa
        $ssF = new Spreadsheet;
        $wsF = $ssF->getActiveSheet();
        $wsF->fromArray([
            ['Timestamp', 'Kabupaten/Kota', 'Kecamatan', 'Desa', 'Nama PCS', 'Nomor HP PCS', 'Nama PMS', 'Nomor HP PMS', 'Id Segmen', 'Tanggal Pelaksanaan KSA', 'Fenomena pada titik amatan', 'Fenomena di sekitar titik amatan', 'Komoditas'],
            ['2025-02-10 10:00:00', '3509 Jember', $district->name, 'TEST_DESA', 'TEST_NAMA_PCS', '081200000000', 'TEST_NAMA_PMS', '081300000000', '350901001', '2025-02-10', 'Serangan wereng batang coklat ringan pada petak sawah', 'Sebagian petani menunda tanam karena hujan deras', 'Padi'],
            ['2024-08-29 10:00:00', '3509 Jember', 'Aaaa', 'Bbbb', 'TEST_NAMA', '081200000000', 'TEST', '081200000000', '12345', '2024-08-29', 'Hshsusjsjs', 'Aaaaa', 'Padi'],
        ]);
        $fenPath = $this->writeXlsx('Fenomena KSA TEST', $ssF);
        $this->artisan('data-strategis:import', ['jenis' => 'fenomena', '--file' => $fenPath])->assertExitCode(0);

        $this->assertSame(1, BpsFieldPhenomenon::where('desa_nama', 'TEST_DESA')->count());
        $fResp = $this->actingAs($statistisi)->getJson('/api/v1/reference/bps-phenomena?q=wereng')->assertOk();
        $this->assertStringNotContainsString('TEST_NAMA', $fResp->getContent() ?: '');
        $this->assertStringNotContainsString('081200000000', $fResp->getContent() ?: '');

        // Viewer pada bpsPhenomena: id_segmen & nks disamarkan (null)
        $vFen = $this->actingAs($viewer)
            ->getJson('/api/v1/reference/bps-phenomena?q=wereng')
            ->assertOk()->json('data');
        $this->assertNotEmpty($vFen);
        $this->assertNull($vFen[0]['id_segmen']);
        $this->assertNull($vFen[0]['nks']);

        // 3. Validasi silang provitas (P1-2): 64 ku/ha GKP * 0.8602 = 55.05 ku/ha GKG; laporan 95 ku/ha GKG -> menyimpang >25%
        $report = new Report(['district_id' => $district->id, 'commodity' => 'padi', 'report_type' => 'harvest']);
        $report->report_date = now()->setDate(2094, 2, 15);
        $detail = new ReportHarvestDetail(['commodity' => 'padi', 'productivity_ku_ha_gkg' => 95.0]);
        $report->setRelation('harvestDetail', $detail);

        /** @var PlausibilityCheckService $plausibility */
        $plausibility = app(PlausibilityCheckService::class);
        $flags = $plausibility->check($report);
        $codes = array_column($flags, 'kode');
        $this->assertContains('deviasi_provitas_bps', $codes);
    }

    public function test_presedensi_vintage_lintas_importer_bps_region_code(): void
    {
        $this->assertTrue(
            BpsRegionCode::shouldOverwrite('sementara', 'KSA 2025.12', 'sementara', 'FASE 2026.09')
        );
        $this->assertFalse(
            BpsRegionCode::shouldOverwrite('sementara', 'FASE 2026.09', 'sementara', 'KSA 2025.12')
        );
    }
}
