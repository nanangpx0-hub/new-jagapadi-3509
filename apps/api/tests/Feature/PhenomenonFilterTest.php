<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PhenomenonFilterTest extends TestCase
{
    use DatabaseTransactions;

    private function buatLaporan(User $user, District $district, string $commodity, int $year): void
    {
        Report::create([
            'report_type' => 'harvest',
            'user_id' => $user->id,
            'status' => 'Diverifikasi',
            'report_date' => sprintf('%04d-06-15', $year),
            'district_id' => $district->id,
            'commodity' => $commodity,
        ]);
    }

    public function test_tanpa_parameter_hanya_padi_tahun_berjalan_yang_dihitung(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $year = 2077;

        $this->buatLaporan($admin, $district, 'padi', $year);
        $this->buatLaporan($admin, $district, 'padi', $year - 1);
        $this->buatLaporan($admin, $district, 'tembakau', $year);

        $data = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year='.$year)
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $data['regency']['total_reports']);
        $this->assertSame('Tahun '.$year, $data['period_label']);
    }

    public function test_filter_commodity_tahun_dan_bulan_diterapkan_ke_laporan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $this->buatLaporan($admin, $district, 'jagung', 2099);
        $this->buatLaporan($admin, $district, 'padi', 2099);

        $total = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2099&month=6&commodity=jagung')
            ->assertOk()
            ->json('data.regency.total_reports');
        $this->assertSame(1, $total);
    }

    public function test_subround_dan_quarter_tidak_boleh_bersamaan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2026&subround=1&quarter=1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('subround');

        $this->actingAs($admin)
            ->get('/api/phenomena/export?year=2026&subround=1&quarter=1')
            ->assertUnprocessable();
    }

    public function test_default_hanya_laporan_diverifikasi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $year = 2077;

        $this->buatLaporan($admin, $district, 'padi', $year);

        Report::create([
            'report_type' => 'harvest',
            'user_id' => $admin->id,
            'status' => 'Submitted',
            'report_date' => sprintf('%04d-06-16', $year),
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        $default = $this->actingAs($admin)->getJson('/api/phenomena/summary?year='.$year)->assertOk()->json('data');
        $this->assertSame(1, $default['regency']['total_reports']);
        $this->assertSame('terverifikasi', $default['data_status']);

        // Kebijakan validasi: laporan belum tervalidasi TIDAK pernah masuk dashboard,
        // walau klien meminta include_unverified / alias lamanya.
        $semua = $this->actingAs($admin)->getJson('/api/phenomena/summary?year='.$year.'&include_unverified=1')->assertOk()->json('data');
        $this->assertSame(1, $semua['regency']['total_reports']);
        $this->assertSame('terverifikasi', $semua['data_status']);

        // Alias lama tetap diterima (deprecated) tetapi diabaikan.
        $alias = $this->actingAs($admin)->getJson('/api/phenomena/summary?year='.$year.'&include_submitted=1')->assertOk()->json('data');
        $this->assertSame(1, $alias['regency']['total_reports']);
        $aliasLama = $this->actingAs($admin)->getJson('/api/phenomena/summary?year='.$year.'&only_verified=1')->assertOk()->json('data');
        $this->assertSame(1, $aliasLama['regency']['total_reports']);
    }

    /** @return array<string, mixed> */
    private function buatLaporanTipe(User $user, District $district, string $type, ?string $commodity, string $date): void
    {
        Report::create([
            'report_type' => $type, 'user_id' => $user->id, 'status' => 'Diverifikasi',
            'report_date' => $date, 'district_id' => $district->id, 'commodity' => $commodity,
        ]);
    }

    public function test_laporan_non_komoditas_tetap_terhitung_pada_filter_padi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $this->buatLaporanTipe($admin, $district, 'harvest', 'padi', '2085-06-10');
        $this->buatLaporanTipe($admin, $district, 'weather', null, '2085-06-11');
        $this->buatLaporanTipe($admin, $district, 'irrigation', 'non_komoditas', '2085-06-12');

        $data = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2085')
            ->assertOk()->json('data');

        $this->assertSame(3, $data['regency']['total_reports']);
        $this->assertEquals(1, $data['regency']['weather_count']);
        $this->assertEquals(1, $data['regency']['irrigation_count']);
    }

    public function test_komoditas_spesifik_vs_semua_komoditas(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $this->buatLaporanTipe($admin, $district, 'harvest', 'padi', '2086-06-10');
        $this->buatLaporanTipe($admin, $district, 'harvest', 'tembakau', '2086-06-11');

        $default = $this->actingAs($admin)->getJson('/api/phenomena/summary?year=2086')->assertOk()->json('data');
        $this->assertSame(1, $default['regency']['total_reports']);

        $semua = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2086&commodity=all')->assertOk()->json('data');
        $this->assertSame(2, $semua['regency']['total_reports']);

        $tembakau = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2086&commodity=tembakau')->assertOk()->json('data');
        $this->assertSame(1, $tembakau['regency']['total_reports']);

        $semuaAlias = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2086&commodity=semua')->assertOk()->json('data');
        $this->assertSame(2, $semuaAlias['regency']['total_reports']);
    }

    public function test_validasi_month_dan_year_wajar(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $this->actingAs($admin)->getJson('/api/phenomena/summary?month=13')
            ->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->actingAs($admin)->getJson('/api/phenomena/summary?year=1999')
            ->assertUnprocessable()->assertJsonValidationErrors('year');
    }
}
