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
        $year = (int) now()->year;

        $this->buatLaporan($admin, $district, 'padi', $year);
        $this->buatLaporan($admin, $district, 'padi', $year - 1);
        $this->buatLaporan($admin, $district, 'tembakau', $year);

        $data = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary')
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
        $year = (int) now()->year;

        $this->buatLaporan($admin, $district, 'padi', $year);

        Report::create([
            'report_type' => 'harvest',
            'user_id' => $admin->id,
            'status' => 'Submitted',
            'report_date' => sprintf('%04d-06-16', $year),
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        $default = $this->actingAs($admin)->getJson('/api/phenomena/summary')->assertOk()->json('data');
        $this->assertSame(1, $default['regency']['total_reports']);
        $this->assertSame('terverifikasi', $default['data_status']);

        $semua = $this->actingAs($admin)->getJson('/api/phenomena/summary?include_unverified=1')->assertOk()->json('data');
        $this->assertSame(2, $semua['regency']['total_reports']);
        $this->assertSame('termasuk_belum_terverifikasi', $semua['data_status']);

        // Alias lama tetap diterima (deprecated).
        $alias = $this->actingAs($admin)->getJson('/api/phenomena/summary?include_submitted=1')->assertOk()->json('data');
        $this->assertSame(2, $alias['regency']['total_reports']);
        $aliasLama = $this->actingAs($admin)->getJson('/api/phenomena/summary?only_verified=1')->assertOk()->json('data');
        $this->assertSame(1, $aliasLama['regency']['total_reports']);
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
