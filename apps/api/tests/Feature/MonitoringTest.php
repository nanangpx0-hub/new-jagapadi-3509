<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\Report;
use App\Models\ReportStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class MonitoringTest extends TestCase
{
    use DatabaseTransactions;

    private function ksa(District $district): void
    {
        KsaMonthly::create([
            'district_id' => $district->id, 'year' => 2093, 'month' => 6, 'commodity' => 'padi',
            'harvest_area_ha' => 50, 'puso_area_ha' => 100,
            'source' => 'impor_bps', 'release_status' => 'tetap',
        ]);
    }

    public function test_kecamatan_silent_dan_ringkasan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $this->ksa($district);

        $data = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/monitoring?year=2093&month=6')->assertOk()->json('data');

        $row = collect($data['kecamatan'])->firstWhere('district_id', $district->id);
        $this->assertTrue($row['silent']);
        $this->assertEquals(100, $row['ksa_luas_puso_ha']);
        $this->assertCount(31, $data['kecamatan']);
        $this->assertArrayHasKey('persen_kecamatan_terlapor', $data['ringkasan']);
    }

    public function test_lag_dan_backlog_dihitung_benar(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $laporan = Report::create([
            'report_type' => 'pest', 'user_id' => $admin->id, 'status' => Report::STATUS_VERIFIED,
            'report_date' => '2093-06-10', 'event_date' => '2093-06-01',
            'district_id' => $district->id, 'commodity' => 'padi',
        ]);
        DB::table('reports')->where('id', $laporan->id)->update(['created_at' => '2093-06-04 08:00:00']);
        ReportStatusHistory::create([
            'report_id' => $laporan->id, 'from_status' => 'Draf', 'to_status' => Report::STATUS_SUBMITTED,
            'actor_id' => $admin->id, 'created_at' => '2093-06-04 09:00:00',
        ]);
        ReportStatusHistory::create([
            'report_id' => $laporan->id, 'from_status' => 'Submitted', 'to_status' => Report::STATUS_VERIFIED,
            'actor_id' => $admin->id, 'created_at' => '2093-06-06 09:00:00',
        ]);

        $backlog = Report::create([
            'report_type' => 'pest', 'user_id' => $admin->id, 'status' => Report::STATUS_SUBMITTED,
            'report_date' => '2093-06-11', 'district_id' => $district->id, 'commodity' => 'padi',
        ]);
        DB::table('reports')->where('id', $backlog->id)->update(['created_at' => now()->subDays(10)]);

        $data = $this->actingAs($admin)
            ->getJson('/api/v1/analytics/monitoring?year=2093&month=6')->assertOk()->json('data');
        $row = collect($data['kecamatan'])->firstWhere('district_id', $district->id);

        $this->assertEquals(2, $row['jumlah_laporan']);
        $this->assertEquals(1, $row['jumlah_terverifikasi']);
        $this->assertEquals(3, $row['median_lag_lapor_hari']);
        $this->assertEquals(2, $row['median_lag_verifikasi_hari']);
        $this->assertEquals(1, $row['backlog_submitted']);
        $this->assertEquals(1, $data['ringkasan']['total_backlog']);
    }

    public function test_jumlah_query_terbatas_dan_akses_dibatasi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($admin)->getJson('/api/v1/analytics/monitoring?year=2093')->assertOk();
        $jumlah = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();
        $this->assertLessThan(15, $jumlah);

        $this->actingAs($viewer)->getJson('/api/v1/analytics/monitoring?year=2093')->assertForbidden();
        $this->actingAs($petugas)->getJson('/api/v1/analytics/monitoring?year=2093')->assertForbidden();
    }
}
