<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\ReportStatusHistory;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class PrivacyRegressionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_viewer_detail_laporan_tidak_mengembalikan_verifikator_dan_riwayat_status(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $report = Report::create([
            'report_type' => 'pest',
            'user_id' => $admin->id,
            'verified_by' => $admin->id,
            'verified_at' => now(),
            'status' => Report::STATUS_VERIFIED,
            'report_date' => '2095-02-15',
            'event_date' => '2095-02-15',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        ReportStatusHistory::create([
            'report_id' => $report->id,
            'from_status' => 'Submitted',
            'to_status' => Report::STATUS_VERIFIED,
            'actor_id' => $admin->id,
            'created_at' => now(),
        ]);

        // Sanity check: admin tetap melihat kedua relasi
        $adminData = $this->actingAs($admin)
            ->getJson('/api/reports/'.$report->id)
            ->assertOk()
            ->json('data');
        $this->assertArrayHasKey('verified_by_user', $adminData);
        $this->assertArrayHasKey('status_histories', $adminData);

        // Regresi privasi: viewer tidak boleh menerima verified_by_user maupun status_histories
        $viewerData = $this->actingAs($viewer)
            ->getJson('/api/reports/'.$report->id)
            ->assertOk()
            ->json('data');
        $this->assertArrayNotHasKey('verified_by_user', $viewerData);
        $this->assertArrayNotHasKey('status_histories', $viewerData);
    }

    public function test_viewer_pdrb_mengembalikan_sumber_kosong_pada_setiap_subkategori(): void
    {
        $statistisi = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        $report = Report::create([
            'report_type' => 'harvest',
            'user_id' => $statistisi->id,
            'status' => Report::STATUS_VERIFIED,
            'report_date' => '2095-02-15',
            'event_date' => '2095-02-15',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ]);

        ReportHarvestDetail::create([
            'report_id' => $report->id,
            'commodity' => 'padi',
            'harvest_area_ha' => 10.0,
            'harvest_volume' => 60.0,
            'volume_unit' => 'ton',
            'productivity_ton_ha' => 6.0,
        ]);

        $subkategori = $this->actingAs($viewer)
            ->getJson('/api/v1/phenomena/pdrb?year=2095&quarter=1')
            ->assertOk()
            ->json('data.subkategori');

        $this->assertIsArray($subkategori);
        $this->assertNotEmpty($subkategori);

        foreach ($subkategori as $item) {
            $this->assertArrayHasKey('sumber', $item);
            $this->assertSame([], $item['sumber']);
        }
    }

    public function test_ekspor_csv_fenomena_meng_escape_formula_berawalan_sama_dengan(): void
    {
        $statistisi = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();

        Report::create([
            'report_type' => 'pest',
            'user_id' => $statistisi->id,
            'status' => Report::STATUS_VERIFIED,
            'report_date' => '2095-02-15',
            'event_date' => '2095-02-15',
            'district_id' => $district->id,
            'commodity' => 'padi',
            'ksa_phase' => '=SUM(A1)',
        ]);

        $response = $this->actingAs($statistisi)
            ->get('/api/phenomena/export?year=2095&with_metadata=0')
            ->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString("'=SUM(A1)", $csv);
        $this->assertStringNotContainsString(',=SUM(A1)', $csv);
    }
}
