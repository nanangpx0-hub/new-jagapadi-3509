<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\Report;
use App\Models\ReportEquipmentDetail;
use App\Models\ReportFertilizerDetail;
use App\Models\ReportHarvestDetail;
use App\Models\ReportIrrigationDetail;
use App\Models\ReportPestDetail;
use App\Models\User;
use App\Models\Village;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class DashboardAnalyticsTest extends TestCase
{
    use DatabaseTransactions;

    private function makeDistrict(string $suffix): District
    {
        $code = '35.09.'.str_pad($suffix, 2, '0', STR_PAD_LEFT);

        return District::create([
            'code' => $code,
            'name' => 'Kecamatan Test '.$suffix,
            'regency_bps_code' => '3509',
        ]);
    }

    private function makeVillage(District $district, string $suffix): Village
    {
        return Village::create([
            'district_id' => $district->id,
            'code' => $district->code.'.'.str_pad($suffix, 4, '0', STR_PAD_LEFT),
            'name' => 'Desa Test '.$suffix,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeReport(User $user, District $district, ?Village $village, array $overrides = []): Report
    {
        $base = [
            'report_number' => 'RPT-'.strtoupper(bin2hex(random_bytes(4))),
            'report_type' => 'pest',
            'commodity' => 'padi',
            'user_id' => $user->id,
            'status' => Report::STATUS_VERIFIED,
            'report_date' => '2099-06-15',
            'event_date' => '2099-06-15',
            'district_id' => $district->id,
            'village_id' => $village?->id,
            'location_name' => 'Lokasi Uji',
            'latitude' => -8.1700,
            'longitude' => 113.7000,
            'notes' => null,
        ];

        return Report::create(array_merge($base, $overrides));
    }

    public function test_admin_melihat_ringkasan_lengkap_enam_kategori_dan_seluruh_status(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = $this->makeDistrict('91');
        $village = $this->makeVillage($district, '1');

        $pest = $this->makeReport($admin, $district, $village, [
            'report_type' => 'pest', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-06-10',
        ]);
        $optId = (int) Opt::query()->value('id');
        ReportPestDetail::create([
            'report_id' => $pest->id,
            'opt_id' => $optId,
            'intensity_level' => 'Ringan',
            'affected_area_ha' => 1.5,
            'threatened_area_ha' => 2.25,
        ]);

        $equipment = $this->makeReport($admin, $district, $village, [
            'report_type' => 'equipment', 'status' => Report::STATUS_SUBMITTED, 'event_date' => '2099-06-11',
        ]);
        ReportEquipmentDetail::create([
            'report_id' => $equipment->id,
            'equipment_category' => 'Traktor Roda 2',
            'equipment_name' => 'Traktor',
            'unit_count' => 3,
            'condition_status' => 'Baik',
        ]);

        $fertilizer = $this->makeReport($admin, $district, $village, [
            'report_type' => 'fertilizer', 'status' => Report::STATUS_DRAFT, 'event_date' => '2099-06-12',
        ]);
        ReportFertilizerDetail::create([
            'report_id' => $fertilizer->id,
            'fertilizer_type' => 'Urea',
            'availability_status' => 'Tersedia',
        ]);

        $bibit = $this->makeReport($admin, $district, $village, [
            'report_type' => 'harvest', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-06-13',
            'notes' => 'Laporan bibit varietas unggul',
        ]);
        ReportHarvestDetail::create([
            'report_id' => $bibit->id,
            'commodity' => 'padi',
            'variety' => 'Inpari 32',
            'harvest_area_ha' => 1.0,
            'harvest_volume' => 6.0,
            'volume_unit' => 'ton',
        ]);

        $irrigation = $this->makeReport($admin, $district, $village, [
            'report_type' => 'irrigation', 'status' => Report::STATUS_REJECTED, 'event_date' => '2099-06-14',
        ]);
        ReportIrrigationDetail::create([
            'report_id' => $irrigation->id,
            'irrigation_area_name' => 'DI Test',
            'channel_type' => 'Primer',
            'physical_condition' => 'Rusak Ringan',
            'water_discharge_status' => 'Normal',
            'repair_status' => 'Belum Diperbaiki',
            'service_area_ha' => 10.5,
        ]);

        $this->makeReport($admin, $district, $village, [
            'report_type' => 'weather', 'status' => Report::STATUS_SUBMITTED, 'event_date' => '2099-06-15',
        ]);

        $response = $this->actingAs($admin)->getJson('/api/v1/analytics/dashboard-summary?date_from=2099-06-01&date_to=2099-06-30');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.scope', 'all')
            ->assertJsonStructure([
                'data' => [
                    'scope',
                    'summary' => ['total', 'verified', 'submitted', 'draft', 'rejected', 'with_coordinates', 'districts_covered', 'villages_covered'],
                    'categories' => [
                        'hama' => ['total', 'verified', 'submitted', 'draft', 'rejected', 'affected_area_ha', 'threatened_area_ha', 'by_intensity'],
                        'alsintan' => ['total', 'verified', 'submitted', 'draft', 'rejected', 'total_units', 'by_condition'],
                        'pupuk' => ['total', 'verified', 'submitted', 'draft', 'rejected', 'by_availability'],
                        'bibit' => ['total', 'verified', 'submitted', 'draft', 'rejected', 'top_varieties', 'note'],
                        'irigasi' => ['total', 'verified', 'submitted', 'draft', 'rejected', 'service_area_ha', 'by_condition'],
                        'lainnya' => ['total', 'verified', 'submitted', 'draft', 'rejected', 'breakdown'],
                    ],
                    'reporters' => ['summary', 'top_reporters'],
                    'map_points',
                    'trends' => ['granularity', 'series', 'by_district', 'by_village'],
                ],
            ]);

        $response->assertJsonPath('data.summary.total', 6);
        $response->assertJsonPath('data.summary.verified', 2);
        $response->assertJsonPath('data.summary.submitted', 2);
        $response->assertJsonPath('data.summary.draft', 1);
        $response->assertJsonPath('data.summary.rejected', 1);
        $response->assertJsonPath('data.categories.hama.total', 1);
        $response->assertJsonPath('data.categories.alsintan.total', 1);
        $response->assertJsonPath('data.categories.alsintan.total_units', 3);
        $response->assertJsonPath('data.categories.pupuk.total', 1);
        $response->assertJsonPath('data.categories.bibit.total', 1);
        $response->assertJsonPath('data.categories.irigasi.total', 1);
        // Laporan panen bercatatan "bibit" masuk Bibit saja, tidak dihitung lagi di Lainnya.
        $response->assertJsonPath('data.categories.bibit.top_varieties.0.name', 'Inpari 32');
        $response->assertJsonPath('data.categories.lainnya.total', 1);
        $response->assertJsonPath('data.categories.lainnya.breakdown.harvest', 0);
        $response->assertJsonPath('data.categories.lainnya.breakdown.weather', 1);

        $categoryTotal = collect($response->json('data.categories'))->sum('total');
        $this->assertSame($response->json('data.summary.total'), $categoryTotal, 'Jumlah enam kategori harus sama dengan total laporan');
        foreach ($response->json('data.trends.by_district') as $row) {
            $sum = $row['hama'] + $row['alsintan'] + $row['pupuk'] + $row['bibit'] + $row['irigasi'] + $row['lainnya'];
            $this->assertSame($row['total'], $sum, 'Rincian kategori per kecamatan harus sama dengan totalnya');
        }

        $mapPoints = $response->json('data.map_points');
        $this->assertIsArray($mapPoints);
        $this->assertCount(6, $mapPoints);

        $reporters = $response->json('data.reporters.top_reporters');
        $this->assertIsArray($reporters);
        $this->assertNotEmpty($reporters);
        $this->assertSame($admin->id, $reporters[0]['user_id']);
        $this->assertSame(6, $reporters[0]['total_laporan']);
    }

    public function test_viewer_hanya_melihat_laporan_resmi_terverifikasi_atau_diarsipkan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $district = $this->makeDistrict('92');
        $village = $this->makeVillage($district, '1');

        $verified = $this->makeReport($admin, $district, $village, [
            'report_type' => 'pest', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-07-10',
        ]);
        $optId = (int) Opt::query()->value('id');
        ReportPestDetail::create(['report_id' => $verified->id, 'opt_id' => $optId, 'intensity_level' => 'Sedang', 'affected_area_ha' => 1.0]);

        $this->makeReport($admin, $district, $village, [
            'report_type' => 'pest', 'status' => Report::STATUS_SUBMITTED, 'event_date' => '2099-07-11',
        ]);
        $this->makeReport($admin, $district, $village, [
            'report_type' => 'equipment', 'status' => Report::STATUS_DRAFT, 'event_date' => '2099-07-12',
        ]);
        $this->makeReport($admin, $district, $village, [
            'report_type' => 'fertilizer', 'status' => Report::STATUS_REJECTED, 'event_date' => '2099-07-13',
        ]);
        $this->makeReport($admin, $district, $village, [
            'report_type' => 'irrigation', 'status' => Report::STATUS_ARCHIVED, 'event_date' => '2099-07-14',
        ]);

        $response = $this->actingAs($viewer)->getJson('/api/v1/analytics/dashboard-summary?date_from=2099-07-01&date_to=2099-07-31&verified_only=0');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.scope', 'official');

        $response->assertJsonPath('data.summary.total', 2);
        $response->assertJsonPath('data.summary.verified', 2);
        $response->assertJsonPath('data.summary.submitted', 0);
        $response->assertJsonPath('data.summary.draft', 0);
        $response->assertJsonPath('data.summary.rejected', 0);

        $response->assertJsonPath('data.categories.hama.total', 1);
        $response->assertJsonPath('data.categories.alsintan.total', 0);
        $response->assertJsonPath('data.categories.pupuk.total', 0);
        $response->assertJsonPath('data.categories.irigasi.total', 1);

        $mapPoints = $response->json('data.map_points');
        $this->assertIsArray($mapPoints);
        $this->assertCount(2, $mapPoints);
        $statuses = array_column($mapPoints, 'status');
        sort($statuses);
        $this->assertSame([Report::STATUS_ARCHIVED, Report::STATUS_VERIFIED], $statuses);

        $top = $response->json('data.reporters.top_reporters');
        $this->assertIsArray($top);
        $this->assertCount(1, $top);
        $this->assertSame(2, $top[0]['total_laporan']);
    }

    public function test_granularitas_mengembalikan_series_sesuai_mode(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = $this->makeDistrict('93');
        $village = $this->makeVillage($district, '1');

        $this->makeReport($admin, $district, $village, [
            'report_type' => 'pest', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-01-05',
        ]);
        $this->makeReport($admin, $district, $village, [
            'report_type' => 'equipment', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-01-20',
        ]);

        foreach (['daily', 'weekly', 'monthly', 'yearly'] as $granularity) {
            $response = $this->actingAs($admin)->getJson('/api/v1/analytics/dashboard-summary?granularity='.$granularity.'&date_from=2099-01-01&date_to=2099-01-31');

            $response->assertOk()
                ->assertJsonPath('data.trends.granularity', $granularity);

            $series = $response->json('data.trends.series');
            $this->assertIsArray($series);
            $this->assertNotEmpty($series, 'Series kosong untuk granularitas '.$granularity);

            $first = $series[0];
            $this->assertIsArray($first);
            foreach (['key', 'label', 'total', 'hama', 'alsintan', 'pupuk', 'bibit', 'irigasi', 'lainnya'] as $field) {
                $this->assertArrayHasKey($field, $first, 'Field '.$field.' hilang pada granularitas '.$granularity);
            }
        }
    }

    public function test_filter_district_dan_village_menyaring_hasil_agregasi(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $districtA = $this->makeDistrict('94');
        $districtB = $this->makeDistrict('95');
        $villageA1 = $this->makeVillage($districtA, '1');
        $villageA2 = $this->makeVillage($districtA, '2');
        $villageB1 = $this->makeVillage($districtB, '1');

        $this->makeReport($admin, $districtA, $villageA1, [
            'report_type' => 'pest', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-08-01',
            'latitude' => -8.11, 'longitude' => 113.71,
        ]);
        $this->makeReport($admin, $districtA, $villageA2, [
            'report_type' => 'equipment', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-08-02',
            'latitude' => -8.12, 'longitude' => 113.72,
        ]);
        $this->makeReport($admin, $districtB, $villageB1, [
            'report_type' => 'irrigation', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-08-03',
            'latitude' => -8.13, 'longitude' => 113.73,
        ]);

        $byDistrict = $this->actingAs($admin)->getJson('/api/v1/analytics/dashboard-summary?date_from=2099-08-01&date_to=2099-08-31&district_id='.$districtA->id);
        $byDistrict->assertOk();
        $byDistrict->assertJsonPath('data.summary.total', 2);
        $byDistrict->assertJsonPath('data.categories.hama.total', 1);
        $byDistrict->assertJsonPath('data.categories.alsintan.total', 1);
        $byDistrict->assertJsonPath('data.categories.irigasi.total', 0);

        $districtRows = $byDistrict->json('data.trends.by_district');
        $this->assertIsArray($districtRows);
        $this->assertCount(1, $districtRows);
        $this->assertSame($districtA->id, $districtRows[0]['district_id']);

        $mapDistrict = $byDistrict->json('data.map_points');
        $this->assertIsArray($mapDistrict);
        $this->assertCount(2, $mapDistrict);
        $this->assertSame([$districtA->id, $districtA->id], array_column($mapDistrict, 'district_id'));

        $byVillage = $this->actingAs($admin)->getJson('/api/v1/analytics/dashboard-summary?date_from=2099-08-01&date_to=2099-08-31&district_id='.$districtA->id.'&village_id='.$villageA1->id);
        $byVillage->assertOk();
        $byVillage->assertJsonPath('data.summary.total', 1);
        $byVillage->assertJsonPath('data.categories.hama.total', 1);
        $byVillage->assertJsonPath('data.categories.alsintan.total', 0);

        $villageRows = $byVillage->json('data.trends.by_village');
        $this->assertIsArray($villageRows);
        $this->assertCount(1, $villageRows);
        $this->assertSame($villageA1->id, $villageRows[0]['village_id']);

        $mapVillage = $byVillage->json('data.map_points');
        $this->assertIsArray($mapVillage);
        $this->assertCount(1, $mapVillage);
        $this->assertSame($villageA1->id, $mapVillage[0]['village_id']);
    }

    public function test_petugas_murni_hanya_melihat_laporan_milik_sendiri(): void
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = $this->makeDistrict('96');
        $village = $this->makeVillage($district, '1');

        $own = $this->makeReport($petugas, $district, $village, [
            'report_type' => 'pest', 'status' => Report::STATUS_SUBMITTED, 'event_date' => '2099-09-10',
            'latitude' => -8.20, 'longitude' => 113.80,
        ]);
        $optId = (int) Opt::query()->value('id');
        ReportPestDetail::create(['report_id' => $own->id, 'opt_id' => $optId, 'intensity_level' => 'Berat', 'affected_area_ha' => 2.0]);

        $this->makeReport($admin, $district, $village, [
            'report_type' => 'equipment', 'status' => Report::STATUS_VERIFIED, 'event_date' => '2099-09-11',
            'latitude' => -8.21, 'longitude' => 113.81,
        ]);
        $this->makeReport($admin, $district, $village, [
            'report_type' => 'irrigation', 'status' => Report::STATUS_SUBMITTED, 'event_date' => '2099-09-12',
            'latitude' => -8.22, 'longitude' => 113.82,
        ]);

        $response = $this->actingAs($petugas)->getJson('/api/v1/analytics/dashboard-summary?date_from=2099-09-01&date_to=2099-09-30');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.scope', 'own');

        $response->assertJsonPath('data.summary.total', 1);
        $response->assertJsonPath('data.summary.submitted', 1);
        $response->assertJsonPath('data.categories.hama.total', 1);
        $response->assertJsonPath('data.categories.alsintan.total', 0);
        $response->assertJsonPath('data.categories.irigasi.total', 0);

        $mapPoints = $response->json('data.map_points');
        $this->assertIsArray($mapPoints);
        $this->assertCount(1, $mapPoints);
        $this->assertSame($own->id, $mapPoints[0]['id']);

        $top = $response->json('data.reporters.top_reporters');
        $this->assertIsArray($top);
        $this->assertCount(1, $top);
        $this->assertSame($petugas->id, $top[0]['user_id']);
        $this->assertSame(1, $top[0]['total_laporan']);
    }
}
