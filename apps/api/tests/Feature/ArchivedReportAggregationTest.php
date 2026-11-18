<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

final class ArchivedReportAggregationTest extends TestCase
{
    use DatabaseTransactions;

    private function laporan(User $admin, District $district): Report
    {
        $report = Report::create([
            'report_type' => 'harvest', 'user_id' => $admin->id,
            'status' => Report::STATUS_VERIFIED,
            'report_date' => '2088-06-15', 'district_id' => $district->id,
            'commodity' => 'padi',
        ]);
        ReportHarvestDetail::create([
            'report_id' => $report->id, 'commodity' => 'padi',
            'harvest_area_ha' => 10, 'harvest_volume' => 50, 'volume_unit' => 'ton',
        ]);

        return $report;
    }

    public function test_laporan_diarsipkan_tetap_terhitung_di_semua_agregat(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $report = $this->laporan($admin, $district);

        $summary = fn () => $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2088')->assertOk()->json('data');

        $sebelum = $summary();
        $this->assertEquals(1, $sebelum['regency']['total_reports']);
        $this->assertEquals(10, $sebelum['regency']['harvest_area_ha']);

        $this->actingAs($admin)->post('/api/reports/'.$report->id.'/archive')->assertOk();
        $this->assertSame(Report::STATUS_ARCHIVED, $report->fresh()->status);

        $sesudah = $summary();
        $this->assertEquals(1, $sesudah['regency']['total_reports']);
        $this->assertEquals(10, $sesudah['regency']['harvest_area_ha']);

        // CSV
        $csv = $this->actingAs($admin)->get('/api/phenomena/export?year=2088')->assertOk()->streamedContent();
        $this->assertStringContainsString('Diarsipkan', $csv);

        // XLSX sheet Data Mikro mencantumkan status arsip.
        $path = tempnam(sys_get_temp_dir(), 'j1-xlsx-').'.xlsx';
        file_put_contents($path, $this->actingAs($admin)
            ->get('/api/phenomena/export-xlsx?year=2088')->assertOk()->streamedContent());
        $xlsx = IOFactory::load($path);
        unlink($path);
        $this->assertStringContainsString(
            'Diarsipkan',
            (string) $xlsx->getSheetByName('Data Mikro')?->getCell('P2')->getValue()
        );

        // PDRB: tidak ada KSA pada tahun ini sehingga nilai berasal dari laporan.
        $pdrb = $this->actingAs($admin)
            ->getJson('/api/v1/phenomena/pdrb?year=2088&quarter=2')->assertOk()->json('data');
        $pangan = collect($pdrb['subkategori'])->firstWhere('kode', 'tanaman_pangan');
        $this->assertEquals(10, $pangan['indikator_utama']['nilai']);
    }

    public function test_konstanta_status_tersedia(): void
    {
        $this->assertSame(['Diverifikasi', 'Diarsipkan'], Report::AGGREGATABLE_STATUSES);
        $this->assertSame('Draf', Report::STATUS_DRAFT);
        $this->assertSame('Submitted', Report::STATUS_SUBMITTED);
        $this->assertSame('Diverifikasi', Report::STATUS_VERIFIED);
        $this->assertSame('Ditolak', Report::STATUS_REJECTED);
        $this->assertSame('Diarsipkan', Report::STATUS_ARCHIVED);
    }
}
