<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AggregatePerformanceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_agregat_summary_tanpa_regresi_angka_dan_query_terbatas(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::firstOrFail();

        for ($i = 0; $i < 5; $i++) {
            Report::create([
                'report_type' => 'harvest', 'user_id' => $admin->id, 'status' => Report::STATUS_VERIFIED,
                'report_date' => '2089-06-1'.($i + 1), 'district_id' => $district->id,
                'commodity' => 'padi',
            ]);
        }
        KsaMonthly::create([
            'district_id' => $district->id, 'year' => 2089, 'month' => 6, 'commodity' => 'padi',
            'harvest_area_ha' => 100, 'estimated_production_ton' => 500,
            'source' => 'impor_bps', 'release_status' => 'tetap',
        ]);

        // Pemanasan cache permission Spatie.
        $this->actingAs($admin)->getJson('/api/phenomena/summary?year=2089&month=6')->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $data = $this->actingAs($admin)
            ->getJson('/api/phenomena/summary?year=2089&month=6')->assertOk()->json('data');
        $jumlahQuery = count(DB::getQueryLog());
        DB::disableQueryLog();
        DB::flushQueryLog();

        $this->assertEquals(5, $data['regency']['total_reports']);
        $this->assertEquals(100, $data['regency']['ksa_harvest_ha']);
        $this->assertLessThan(30, $jumlahQuery, 'Endpoint summary melakukan terlalu banyak query.');
    }
}
