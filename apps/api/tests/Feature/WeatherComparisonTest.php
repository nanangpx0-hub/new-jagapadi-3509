<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BmkgForecast;
use App\Models\ClimateDaily;
use App\Models\District;
use App\Models\Report;
use App\Models\User;
use App\Models\Village;
use App\Services\PlausibilityCheckService;
use App\Services\WeatherComparisonService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\TestCase;

final class WeatherComparisonTest extends TestCase
{
    use DatabaseTransactions;

    private District $district;

    private const DAY = '2021-03-10';

    protected function setUp(): void
    {
        parent::setUp();
        $this->district = District::orderBy('code')->firstOrFail();
        ClimateDaily::where('district_id', $this->district->id)
            ->whereBetween('date', ['2021-02-01', '2021-03-31'])->delete();
    }

    private function report(string $condition): Report
    {
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $id = (int) $this->actingAs($petugas)->postJson('/api/reports', [
            'report_type' => 'weather',
            'action' => 'draft',
            'district_id' => $this->district->id,
            'report_date' => self::DAY,
            'weather_detail' => ['weather_condition' => $condition],
        ])->assertCreated()->json('data.id');

        return Report::with('weatherDetail')->findOrFail($id);
    }

    /** Isi curah hujan harian satu sumber untuk 30 hari sampai DAY. */
    private function rain(string $source, float $today, float $yesterday = 0.0, float $others = 0.0): void
    {
        $day = Carbon::parse(self::DAY);
        for ($i = 0; $i < 30; $i++) {
            $d = $day->copy()->subDays($i);
            ClimateDaily::create([
                'district_id' => $this->district->id,
                'date' => $d->toDateString(),
                'source' => $source,
                'rain_mm' => $i === 0 ? $today : ($i === 1 ? $yesterday : $others),
            ]);
        }
    }

    public function test_banjir_saat_semua_sumber_kering_diberi_flag(): void
    {
        $this->rain('chirps', 0.2, 0.0);
        $this->rain('era5', 0.5, 0.3);
        $report = $this->report('Banjir');

        $result = app(WeatherComparisonService::class)->compare($report);
        $this->assertSame('berbeda', $result['kesimpulan']);
        $this->assertCount(2, $result['sumber']);

        $flags = app(PlausibilityCheckService::class)->check($report);
        $this->assertContains('cuaca_berbeda_estimasi', array_column($flags, 'kode'));
    }

    public function test_banjir_tidak_diflag_bila_satu_sumber_mencatat_hujan(): void
    {
        $this->rain('chirps', 0.0, 0.0);
        $this->rain('era5', 0.0, 25.0); // hujan lebat kemarin
        $this->assertSame('sesuai', app(WeatherComparisonService::class)->compare($this->report('Banjir'))['kesimpulan']);
    }

    public function test_cerah_saat_semua_sumber_hujan_lebat_diberi_flag(): void
    {
        $this->rain('chirps', 32.0);
        $this->rain('era5', 21.0);
        $this->assertSame('berbeda', app(WeatherComparisonService::class)->compare($this->report('Cerah'))['kesimpulan']);
    }

    public function test_kekeringan_dibanding_hujan_30_hari(): void
    {
        $this->rain('chirps', 5.0, 5.0, 6.0); // ±178 mm / 30 hari
        $this->rain('era5', 4.0, 4.0, 5.5);
        $this->assertSame('berbeda', app(WeatherComparisonService::class)->compare($this->report('Kekeringan'))['kesimpulan']);
    }

    public function test_prakiraan_bmkg_desa_dipakai_bila_tersedia(): void
    {
        $village = Village::where('district_id', $this->district->id)->firstOrFail();
        $report = $this->report('Hujan Lebat');
        $report->update(['village_id' => $village->id]);
        foreach ([9, 12, 15] as $hourWib) {
            BmkgForecast::create([
                'district_id' => $this->district->id,
                'village_id' => $village->id,
                'adm4' => (string) $village->kemendagri_code,
                'valid_at' => Carbon::parse(self::DAY.' '.$hourWib.':00', 'Asia/Jakarta')->setTimezone((string) config('app.timezone')),
                'tp_mm' => 0.0,
                'weather_desc' => 'Cerah',
                'fetched_at' => now(),
            ]);
        }

        $result = app(WeatherComparisonService::class)->compare($report->fresh('weatherDetail'));
        $this->assertSame('bmkg', $result['sumber'][0]['sumber']);
        $this->assertSame('Cerah', $result['sumber'][0]['kondisi']);
        $this->assertSame('berbeda', $result['kesimpulan']); // hanya BMKG tersedia, 0 mm
    }

    public function test_tanpa_data_eksternal_tidak_ada_flag(): void
    {
        $report = $this->report('Hujan Lebat');
        $this->assertSame('tidak_ada_data', app(WeatherComparisonService::class)->compare($report)['kesimpulan']);
        $this->assertNotContains('cuaca_berbeda_estimasi', array_column(app(PlausibilityCheckService::class)->check($report), 'kode'));
    }

    public function test_endpoint_menghormati_akses_dan_jenis_laporan(): void
    {
        $this->rain('era5', 0.0);
        $report = $this->report('Banjir');
        $owner = User::where('email', 'petugas@jagapadi.test')->firstOrFail();

        $this->actingAs($owner)->getJson("/api/reports/{$report->id}/weather-comparison")
            ->assertOk()
            ->assertJsonPath('data.kesimpulan', 'berbeda')
            ->assertJsonPath('data.sumber.0.sumber', 'era5');

        // Viewer tidak boleh melihat draf.
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $this->actingAs($viewer)->getJson("/api/reports/{$report->id}/weather-comparison")->assertForbidden();

        $pest = Report::where('report_type', 'pest')->first();
        if ($pest !== null) {
            $admin = User::where('email', 'admin@jagapadi.test')->firstOrFail();
            $this->actingAs($admin)->getJson("/api/reports/{$pest->id}/weather-comparison")->assertStatus(422);
        }
    }
}
