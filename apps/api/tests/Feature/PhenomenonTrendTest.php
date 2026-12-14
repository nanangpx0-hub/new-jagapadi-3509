<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportPestDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PhenomenonTrendTest extends TestCase
{
    use DatabaseTransactions;

    public function test_trend_membutuhkan_autentikasi(): void
    {
        $this->getJson('/api/v1/phenomena/trend?year=2026')->assertUnauthorized();
        $this->getJson('/api/phenomena/trend?year=2026')->assertUnauthorized();
    }

    public function test_trend_mengembalikan_12_bulan_dan_pembanding_tahun_lalu(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/trend?year=2026')
            ->assertOk()
            ->json('data');

        $this->assertSame(2026, $response['year']);
        $this->assertCount(12, $response['months']);
        $this->assertCount(12, $response['previous_year']);

        $firstMonth = $response['months'][0];
        $this->assertSame(1, $firstMonth['month']);
        $this->assertArrayHasKey('total', $firstMonth);
        $this->assertArrayHasKey('pest', $firstMonth);
        $this->assertArrayHasKey('irrigation', $firstMonth);
        $this->assertArrayHasKey('fertilizer', $firstMonth);
        $this->assertArrayHasKey('harvest', $firstMonth);
        $this->assertArrayHasKey('weather', $firstMonth);
        $this->assertArrayHasKey('equipment', $firstMonth);
        $this->assertArrayHasKey('affected_ha', $firstMonth);
    }

    public function test_hitungan_per_domain_dan_luas_terdampak_benar(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $reportPest = Report::create([
            'report_type' => 'pest',
            'user_id' => $admin->id,
            'status' => 'Diverifikasi',
            'report_date' => '2085-03-10',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);
        ReportPestDetail::create([
            'report_id' => $reportPest->id,
            'opt_id' => 1,
            'intensity_level' => 'Sedang',
            'affected_area_ha' => 3.5,
        ]);

        Report::create([
            'report_type' => 'irrigation',
            'user_id' => $admin->id,
            'status' => 'Diverifikasi',
            'report_date' => '2085-03-15',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        $data = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/trend?year=2085')
            ->assertOk()
            ->json('data');

        $march = collect($data['months'])->firstWhere('month', 3);
        $this->assertNotNull($march);
        $this->assertSame(2, $march['total']);
        $this->assertSame(1, $march['pest']);
        $this->assertSame(1, $march['irrigation']);
        $this->assertSame(3.5, (float) $march['affected_ha']);
    }

    public function test_hanya_terverifikasi_kecuali_include_submitted(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        Report::create([
            'report_type' => 'pest',
            'user_id' => $admin->id,
            'status' => Report::STATUS_SUBMITTED,
            'report_date' => '2086-04-10',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        $onlyVerified = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/trend?year=2086')
            ->assertOk()
            ->json('data');
        $aprilVerified = collect($onlyVerified['months'])->firstWhere('month', 4);
        $this->assertSame(0, $aprilVerified['total']);

        $withSubmitted = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/trend?year=2086&include_submitted=1')
            ->assertOk()
            ->json('data');
        $aprilSubmitted = collect($withSubmitted['months'])->firstWhere('month', 4);
        // Laporan belum tervalidasi tidak masuk dashboard walau include_submitted=1.
        $this->assertSame(0, $aprilSubmitted['total']);
    }

    public function test_filter_komoditas_dan_kecamatan_berlaku(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $districts = District::orderBy('code')->limit(2)->get();
        $d1 = $districts[0];
        $d2 = $districts[1];

        Report::create([
            'report_type' => 'pest',
            'user_id' => $admin->id,
            'status' => 'Diverifikasi',
            'report_date' => '2087-05-10',
            'district_id' => $d1->id,
            'commodity' => 'padi',
        ]);
        Report::create([
            'report_type' => 'pest',
            'user_id' => $admin->id,
            'status' => 'Diverifikasi',
            'report_date' => '2087-05-12',
            'district_id' => $d2->id,
            'commodity' => 'jagung',
        ]);

        // Filter kecamatan
        $resD1 = $this->actingAs($admin)
            ->getJson("/api/v1/phenomena/trend?year=2087&commodity=all&district_id={$d1->id}")
            ->assertOk()->json('data');
        $mayD1 = collect($resD1['months'])->firstWhere('month', 5);
        $this->assertSame(1, $mayD1['total']);

        // Filter komoditas
        $resJagung = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/trend?year=2087&commodity=jagung')
            ->assertOk()->json('data');
        $mayJagung = collect($resJagung['months'])->firstWhere('month', 5);
        $this->assertSame(1, $mayJagung['total']);
    }

    public function test_petugas_hanya_melihat_data_miliknya(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        Report::create([
            'report_type' => 'pest',
            'user_id' => $admin->id,
            'status' => 'Diverifikasi',
            'report_date' => '2088-06-10',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);
        Report::create([
            'report_type' => 'pest',
            'user_id' => $petugas->id,
            'status' => 'Diverifikasi',
            'report_date' => '2088-06-12',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        $data = $this->actingAs($petugas)
            ->getJson('/api/v1/phenomena/trend?year=2088')
            ->assertOk()->json('data');
        $june = collect($data['months'])->firstWhere('month', 6);
        $this->assertSame(1, $june['total']);
    }

    public function test_viewer_tersupresi_bila_di_bawah_ambang(): void
    {
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        // 1 laporan (< ambang 3)
        Report::create([
            'report_type' => 'pest',
            'user_id' => $admin->id,
            'status' => 'Diverifikasi',
            'report_date' => '2089-07-10',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        $data = $this->actingAs($viewer)
            ->getJson('/api/v1/phenomena/trend?year=2089')
            ->assertOk()->json('data');
        $july = collect($data['months'])->firstWhere('month', 7);
        $this->assertSame('<3', $july['total']);
        $this->assertTrue($july['suppressed']);
        $this->assertNull($july['affected_ha']);
    }
}
