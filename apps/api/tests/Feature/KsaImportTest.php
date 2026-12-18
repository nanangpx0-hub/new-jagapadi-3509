<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class KsaImportTest extends TestCase
{
    use DatabaseTransactions;

    private function csv(string ...$rows): UploadedFile
    {
        $header = "kode_kecamatan,tahun,bulan,komoditas,luas_panen_ha,luas_puso_ha,luas_bera_ha,luas_tanam_ha,produksi_ton,status_rilis,tanggal_rilis,versi\n";

        return UploadedFile::fake()->createWithContent('ksa.csv', $header.implode("\n", $rows)."\n");
    }

    public function test_impor_csv_valid_menyimpan_metadata_sumber_dan_rilis(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $response = $this->actingAs($admin)->post('/api/v1/reference/ksa/import', [
            'file' => $this->csv(
                "{$district->code},2099,1,padi,100.5,2,10,112.5,450,tetap,2099-02-01,v2099.1"
            ),
        ]);

        $response->assertOk()
            ->assertJsonPath('data.inserted', 1)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.rejected', []);

        $row = KsaMonthly::where('district_id', $district->id)
            ->where('year', 2099)->where('month', 1)->where('commodity', 'padi')->firstOrFail();
        $this->assertSame('impor_bps', $row->source);
        $this->assertSame('tetap', $row->release_status);
        $this->assertSame('v2099.1', $row->data_version);
        $this->assertSame($admin->id, $row->imported_by);
        $this->assertFalse($row->isSimulated());
        $this->assertDatabaseHas('activity_log', ['log_name' => 'reference-data']);
    }

    public function test_impor_csv_upsert_dan_penolakan_baris_invalid(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $line = "{$district->code},2099,2,padi,50,0,5,55,200,sementara,2099-03-01,v1";

        $this->actingAs($admin)->post('/api/v1/reference/ksa/import', [
            'file' => $this->csv($line),
        ])->assertJsonPath('data.inserted', 1);

        $response = $this->actingAs($admin)->post('/api/v1/reference/ksa/import', [
            'file' => $this->csv(
                $line,
                "{$district->code},2099,13,padi,10,0,1,11,40,sementara,,v1",
                '999999,2099,3,padi,10,0,1,11,40,sementara,,v1'
            ),
        ]);

        $response->assertOk()
            ->assertJsonPath('data.inserted', 0)
            ->assertJsonPath('data.updated', 1);
        $rejected = $response->json('data.rejected');
        $this->assertCount(2, $rejected);
        $this->assertSame(3, $rejected[0]['baris']);
        $this->assertStringContainsString('Bulan', $rejected[0]['alasan']);
        $this->assertSame(4, $rejected[1]['baris']);
        $this->assertStringContainsString('Kode kecamatan', $rejected[1]['alasan']);
    }

    public function test_impor_ditolak_untuk_petugas_dan_viewer(): void
    {
        foreach (['petugas@jagapadi.test', 'viewer@jagapadi.test'] as $email) {
            $user = User::where('email', $email)->firstOrFail();
            $this->actingAs($user)->post('/api/v1/reference/ksa/import', [
                'file' => $this->csv('350901,2099,1,padi,1,0,0,1,1,sementara,,v1'),
            ])->assertForbidden();
        }
    }

    public function test_daftar_referensi_ksa_dapat_difilter(): void
    {
        $statistisi = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        KsaMonthly::create([
            'district_id' => $district->id,
            'year' => 2099,
            'month' => 4,
            'commodity' => 'jagung',
            'harvest_area_ha' => 10,
            'source' => 'seeder_simulasi',
            'release_status' => 'simulasi',
        ]);

        $this->actingAs($statistisi)
            ->getJson('/api/v1/reference/ksa?tahun=2099&bulan=4&komoditas=jagung&kecamatan='.$district->code)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.kode_kecamatan', $district->code)
            ->assertJsonPath('data.0.is_simulated', true);
    }

    public function test_summary_menandai_data_simulasi_dan_data_impor(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        KsaMonthly::create([
            'district_id' => $district->id, 'year' => 2099, 'month' => 5, 'commodity' => 'padi',
            'source' => 'seeder_simulasi', 'release_status' => 'simulasi', 'data_version' => 'dummy',
        ]);
        KsaMonthly::create([
            'district_id' => $district->id, 'year' => 2099, 'month' => 6, 'commodity' => 'padi',
            'source' => 'impor_bps', 'release_status' => 'tetap', 'data_version' => 'resmi-1',
        ]);

        $simulated = $this->actingAs($petugas)
            ->getJson('/api/phenomena/summary?year=2099&month=5')
            ->assertOk()->json('data.ksa_meta');
        $this->assertTrue($simulated['is_simulated']);
        $this->assertSame('seeder_simulasi', $simulated['source']);

        $official = $this->actingAs($petugas)
            ->getJson('/api/phenomena/summary?year=2099&month=6')
            ->assertOk()->json('data.ksa_meta');
        $this->assertFalse($official['is_simulated']);
        $this->assertSame('impor_bps', $official['source']);
    }
}
