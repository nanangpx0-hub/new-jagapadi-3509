<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class MusimTanamTest extends TestCase
{
    use DatabaseTransactions;

    private function laporan(User $user, District $district, string $date): void
    {
        Report::create([
            'report_type' => 'pest', 'user_id' => $user->id, 'status' => Report::STATUS_VERIFIED,
            'report_date' => $date, 'event_date' => $date,
            'district_id' => $district->id, 'commodity' => 'padi',
        ]);
    }

    public function test_filter_musim_tanam_lintas_tahun(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();

        $this->laporan($admin, $district, '2086-10-15');
        $this->laporan($admin, $district, '2087-02-10');
        $this->laporan($admin, $district, '2086-06-15'); // di luar MT I

        $data = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?musim_tanam=1&tahun_musim=2086')
            ->assertOk()->json('data');

        $this->assertSame('MT I 2086/2087', $data['period_label']);
        $this->assertEquals(2, $data['regency']['total_reports']);
    }

    public function test_musim_tanam_tidak_boleh_dikombinasikan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $this->actingAs($admin)->getJson('/api/phenomena/summary?musim_tanam=1&quarter=2')
            ->assertUnprocessable()->assertJsonValidationErrors('musim_tanam');
    }

    public function test_impor_ksa_menerima_kode_kemendagri(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        // Kode Kemendagri unik dan kini terisi dari seeder: pakai kecamatan
        // pemilik kode 35.09.01 bila ada, agar tidak bentrok.
        $district = District::where('kemendagri_code', '35.09.01')->first() ?? District::firstOrFail();
        $district->update(['kemendagri_code' => '35.09.01']);

        $header = 'kode_kecamatan,tahun,bulan,komoditas,luas_panen_ha,luas_puso_ha,luas_bera_ha,luas_tanam_ha,produksi_ton,status_rilis,tanggal_rilis,versi';
        $csv = $header."\n35.09.01,2085,1,padi,100,0,10,110,400,tetap,2085-02-01,v1\n";

        $this->actingAs($admin)->post('/api/v1/reference/ksa/import', [
            'file' => UploadedFile::fake()->createWithContent('ksa.csv', $csv),
        ])->assertOk()->assertJsonPath('data.inserted', 1);
    }

    public function test_command_impor_kode_kemendagri(): void
    {
        $district = District::firstOrFail();
        $path = tempnam(sys_get_temp_dir(), 'kemendagri-').'.csv';
        file_put_contents($path, "kode_bps,kode_kemendagri\n{$district->code},35.09.99\n9999999,35.09.00\n");

        Artisan::call('bps:import-kemendagri-codes', ['path' => $path]);
        unlink($path);

        $this->assertSame('35.09.99', $district->fresh()->kemendagri_code);
    }

    public function test_filter_musim_tanam_dalam_tahun_sama_hanya_menghitung_bulan_mt(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();

        KsaMonthly::create([
            'district_id' => $district->id,
            'year' => 2084,
            'month' => 1,
            'commodity' => 'padi',
            'harvest_area_ha' => 500,
            'puso_area_ha' => 0,
            'bera_area_ha' => 0,
            'planted_area_ha' => 500,
            'estimated_production_ton' => 2500,
        ]);
        KsaMonthly::create([
            'district_id' => $district->id,
            'year' => 2084,
            'month' => 5,
            'commodity' => 'padi',
            'harvest_area_ha' => 120,
            'puso_area_ha' => 0,
            'bera_area_ha' => 0,
            'planted_area_ha' => 120,
            'estimated_production_ton' => 600,
        ]);

        $data = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?musim_tanam=2&tahun_musim=2084')
            ->assertOk()
            ->json('data');

        $this->assertSame('MT II 2084', $data['period_label']);
        $this->assertEquals(120.0, $data['regency']['ksa_harvest_ha']);
    }
}
