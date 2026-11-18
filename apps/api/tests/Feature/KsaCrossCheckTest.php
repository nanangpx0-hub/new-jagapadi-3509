<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\District;
use App\Models\KsaMonthly;
use App\Models\Opt;
use App\Models\Report;
use App\Models\ReportHarvestDetail;
use App\Models\ReportPestDetail;
use App\Models\ReportWeatherDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class KsaCrossCheckTest extends TestCase
{
    use DatabaseTransactions;

    private const YEAR = 2095;

    private function ksa(District $district, float $harvest, float $puso): void
    {
        KsaMonthly::create([
            'district_id' => $district->id, 'year' => self::YEAR, 'month' => 6, 'commodity' => 'padi',
            'harvest_area_ha' => $harvest, 'puso_area_ha' => $puso,
            'source' => 'impor_bps', 'release_status' => 'tetap',
        ]);
    }

    /** @return array<string, mixed> */
    private function laporan(District $district, string $type, string $status = 'Diverifikasi'): array
    {
        return [
            'report_type' => $type,
            'user_id' => User::where('email', 'admin@jagapadi.test')->firstOrFail()->id,
            'status' => $status,
            'report_date' => self::YEAR.'-06-15',
            'district_id' => $district->id,
            'commodity' => 'padi',
        ];
    }

    /** @return list<array<string, mixed>> */
    private function anomalien(User $user, ?District $district = null): array
    {
        $url = '/api/phenomena/summary?year='.self::YEAR.'&month=6';
        if ($district !== null) {
            $url .= '&district_id='.$district->id;
        }

        return $this->actingAs($user)->getJson($url)->assertOk()->json('data.ksa_crosscheck') ?? [];
    }

    public function test_under_reporting_when_puso_tinggi_tanpa_laporan(): void
    {
        $user = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $this->ksa($district, 0, 100);

        $anomalies = $this->anomalien($user, $district);
        $under = array_values(array_filter($anomalies, static fn (array $a): bool => $a['type'] === 'under_reporting'));

        $this->assertCount(1, $under);
        $this->assertSame('tinggi', $under[0]['severity']);
        $this->assertStringContainsString('tidak ada laporan lapangan', $under[0]['explanation']);

        $notes = $this->actingAs($user)->getJson('/api/phenomena/summary?year='.self::YEAR.'&month=6')
            ->json('data.ksa_crosscheck_notes');
        $this->assertStringContainsString((string) $district->code, implode(' ', $notes));
    }

    public function test_over_reporting_when_laporan_puso_berat_namun_puso_ksa_nol(): void
    {
        $user = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->skip(1)->firstOrFail();
        $this->ksa($district, 100, 0);

        $report = Report::create($this->laporan($district, 'pest'));
        ReportPestDetail::create([
            'report_id' => $report->id,
            'opt_id' => Opt::firstOrFail()->id,
            'intensity_level' => 'Berat',
            'affected_area_ha' => 1,
        ]);

        $over = array_values(array_filter(
            $this->anomalien($user, $district),
            static fn (array $a): bool => $a['type'] === 'over_reporting'
        ));
        $this->assertCount(1, $over);
        $this->assertStringContainsString('Puso/Berat', $over[0]['explanation']);
    }

    public function test_over_reporting_when_luas_lapangan_melebihi_ambang_lbs(): void
    {
        $user = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->skip(2)->firstOrFail();
        $district->update(['lbs_ha' => 10, 'lbs_source' => 'ATR/BPN', 'lbs_year' => 2026]);
        $this->ksa($district, 0, 0);

        $report = Report::create($this->laporan($district, 'weather'));
        ReportWeatherDetail::create([
            'report_id' => $report->id,
            'weather_condition' => 'Banjir',
            'impacted_area_ha' => 50,
        ]);

        $over = array_values(array_filter(
            $this->anomalien($user, $district),
            static fn (array $a): bool => $a['type'] === 'over_reporting'
        ));
        $this->assertCount(1, $over);
        $this->assertStringContainsString('Luas Baku Sawah', $over[0]['explanation']);
    }

    public function test_harvest_deviation_when_luas_panen_menyimpang(): void
    {
        $user = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $this->ksa($district, 100, 0);

        $report = Report::create($this->laporan($district, 'harvest'));
        ReportHarvestDetail::create([
            'report_id' => $report->id,
            'commodity' => 'padi',
            'harvest_area_ha' => 200,
            'harvest_volume' => 1000,
            'volume_unit' => 'kg',
        ]);

        $deviation = array_values(array_filter(
            $this->anomalien($user, $district),
            static fn (array $a): bool => $a['type'] === 'harvest_deviation'
        ));
        $this->assertCount(1, $deviation);
        $this->assertEquals(200.0, $deviation[0]['field_value']);
        $this->assertStringContainsString('Deviasi luas panen', $deviation[0]['explanation']);
    }

    public function test_impor_lbs_menyimpan_data_per_kecamatan(): void
    {
        $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
        $district = District::orderBy('code')->firstOrFail();
        $csv = "kode_kecamatan,luas_baku_ha,sumber,tahun\n{$district->code},1234.56,ATR/BPN,2026\n";
        $file = UploadedFile::fake()->createWithContent('lbs.csv', $csv);

        $this->actingAs($admin)->post('/api/v1/reference/lbs/import', ['file' => $file])
            ->assertOk()->assertJsonPath('data.updated', 1);

        $district->refresh();
        $this->assertEquals(1234.56, $district->lbs_ha);
        $this->assertSame('ATR/BPN', $district->lbs_source);
    }
}
