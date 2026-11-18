<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\Opt;
use App\Models\Report;
use App\Models\ReportPestDetail;
use App\Models\ReportPestFollowup;
use App\Models\Sls;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

final class AreaDeduplicationTest extends TestCase
{
    use DatabaseTransactions;

    private const YEAR = 2094;

    /** @return array<string, mixed> */
    private function laporanHama(District $district, Sls $sls, float $area): array
    {
        $report = Report::create([
            'report_type' => 'pest',
            'user_id' => User::where('email', 'admin@jagapadi.test')->firstOrFail()->id,
            'status' => 'Diverifikasi',
            'report_date' => self::YEAR.'-06-15',
            'district_id' => $district->id,
            'sls_id' => $sls->id,
            'commodity' => 'padi',
        ]);
        ReportPestDetail::create([
            'report_id' => $report->id,
            'opt_id' => Opt::firstOrFail()->id,
            'intensity_level' => 'Sedang',
            'affected_area_ha' => $area,
        ]);

        return ['report' => $report, 'sls' => $sls];
    }

    /** @return array<string, mixed> */
    private function ringkasan(User $user, District $district): array
    {
        $data = $this->actingAs($user)
            ->getJson('/api/phenomena/summary?year='.self::YEAR.'&month=6')
            ->assertOk()->json('data');

        return [
            'row' => collect($data['matrix'])->firstWhere('district_id', $district->id),
            'raw' => $data['raw_sum_ha'],
            'dedup' => $data['dedup_ha'],
        ];
    }

    public function test_dua_laporan_sls_dan_bulan_sama_tidak_dijumlahkan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $sls = Sls::firstOrFail();
        $this->laporanHama($district, $sls, 10.0);
        $this->laporanHama($district, $sls, 7.0);

        $result = $this->ringkasan($admin, $district);

        $this->assertEquals(10.0, $result['row']['affected_pest_ha']);
        $this->assertEquals(17.0, $result['raw']);
        $this->assertEquals(10.0, $result['dedup']);
    }

    public function test_laporan_pada_sls_berbeda_dijumlahkan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        [$slsA, $slsB] = Sls::limit(2)->get()->all();
        $this->laporanHama($district, $slsA, 10.0);
        $this->laporanHama($district, $slsB, 10.0);

        $result = $this->ringkasan($admin, $district);
        $this->assertEquals(20.0, $result['row']['affected_pest_ha']);
    }

    public function test_tindak_lanjut_gerdal_tidak_menambah_luas(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $sls = Sls::firstOrFail();
        $created = $this->laporanHama($district, $sls, 10.0);

        ReportPestFollowup::create([
            'report_id' => $created['report']->id,
            'user_id' => $admin->id,
            'action_date' => self::YEAR.'-06-20',
            'control_method' => 'Kimiawi',
            'controlled_area_ha' => 50.0,
            'outcome_status' => 'Terkendali',
        ]);

        $result = $this->ringkasan($admin, $district);
        $this->assertEquals(10.0, $result['row']['affected_pest_ha']);
    }

    public function test_strategi_sum_dapat_dikonfigurasi(): void
    {
        config()->set('bps.dedup.strategy', 'sum');
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $sls = Sls::firstOrFail();
        $this->laporanHama($district, $sls, 10.0);
        $this->laporanHama($district, $sls, 7.0);

        $result = $this->ringkasan($admin, $district);
        $this->assertEquals(17.0, $result['row']['affected_pest_ha']);
    }
}
