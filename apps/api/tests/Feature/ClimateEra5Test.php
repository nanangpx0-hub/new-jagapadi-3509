<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ClimateDaily;
use App\Models\District;
use App\Models\ExtFetchRun;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class ClimateEra5Test extends TestCase
{
    use DatabaseTransactions;

    private District $district;

    private float $rain = 5.0;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'climate.era5.url' => 'https://om.test/v1/archive',
            'climate.era5.request_delay_ms' => 0,
            'climate.era5.retry_base_ms' => 0,
            'climate.era5.retries' => 1,
        ]);
        $this->district = District::whereNotNull('latitude')->orderBy('code')->firstOrFail();
        ClimateDaily::where('district_id', $this->district->id)->delete();
    }

    /** Respons Open-Meteo tiruan: hujan = $this->rain tiap hari pada rentang yang diminta. */
    private function fakeArchive(): void
    {
        Http::fake(function ($request) {
            $rain = $this->rain;
            $from = Carbon::parse((string) $request['start_date']);
            $to = Carbon::parse((string) $request['end_date']);
            $time = $p = $tmax = [];
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $time[] = $d->toDateString();
                $p[] = $rain;
                $tmax[] = 31.2;
            }

            return Http::response([
                'latitude' => -8.2, 'longitude' => 113.7,
                'daily' => [
                    'time' => $time,
                    'precipitation_sum' => $p,
                    'temperature_2m_max' => $tmax,
                    'temperature_2m_min' => array_fill(0, count($time), 23.0),
                    'temperature_2m_mean' => array_fill(0, count($time), 27.0),
                    'relative_humidity_2m_mean' => array_fill(0, count($time), 85),
                    'wind_speed_10m_max' => array_fill(0, count($time), 10.5),
                    'et0_fao_evapotranspiration' => array_fill(0, count($time), null),
                ],
            ]);
        });
    }

    public function test_perintah_menyimpan_dan_melanjutkan_dari_data_terakhir(): void
    {
        $this->fakeArchive();
        Artisan::call('ext:climate-era5', ['--district' => $this->district->id, '--from' => '2020-01-01', '--to' => '2020-01-31']);

        $rows = ClimateDaily::where('district_id', $this->district->id)->where('source', 'era5');
        $this->assertSame(31, (clone $rows)->count());
        $first = (clone $rows)->orderBy('date')->first();
        $this->assertSame(5.0, $first->rain_mm);
        $this->assertSame(31.2, $first->t_max_c);
        $this->assertNull($first->et0_mm);
        $this->assertSame(-8.2, $first->grid_lat);

        // Tanpa --from: lanjut dari data terakhir dikurangi jendela revisi (14 hari).
        $this->rain = 7.0;
        Artisan::call('ext:climate-era5', ['--district' => $this->district->id, '--to' => '2020-02-05']);
        Http::assertSent(fn ($r) => $r['start_date'] === '2020-01-17' && $r['end_date'] === '2020-02-05');
        $this->assertSame(36, (clone $rows)->count());
        $this->assertSame(7.0, (clone $rows)->where('date', '2020-01-20')->value('rain_mm'));
        $this->assertSame('selesai', ExtFetchRun::where('source', 'era5')->latest('id')->value('status'));
    }

    public function test_kegagalan_dicatat_tanpa_menghentikan_kecamatan_lain(): void
    {
        Http::fake(['om.test/*' => Http::response(['reason' => 'limit'], 429)]);

        $code = Artisan::call('ext:climate-era5', ['--district' => $this->district->id, '--from' => '2020-01-01', '--to' => '2020-01-02']);

        $this->assertSame(1, $code);
        $run = ExtFetchRun::where('source', 'era5')->latest('id')->first();
        $this->assertSame('gagal', $run->status);
        $this->assertStringContainsString('HTTP 429', (string) $run->message);
    }

    public function test_endpoint_bulanan_dengan_normal_dan_anomali(): void
    {
        // Januari 2020 hujan 2 mm/hari, Januari 2021 hujan 4 mm/hari -> normal Januari = 93 mm.
        foreach ([['2020-01', 2.0], ['2021-01', 4.0]] as [$month, $rain]) {
            for ($d = 1; $d <= 31; $d++) {
                ClimateDaily::create([
                    'district_id' => $this->district->id,
                    'date' => sprintf('%s-%02d', $month, $d),
                    'source' => 'era5',
                    'rain_mm' => $rain,
                    't_max_c' => 31,
                    't_min_c' => 23,
                    'rh_mean_pct' => 85,
                ]);
            }
        }
        $viewer = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();

        $data = $this->actingAs($viewer)
            ->getJson('/api/v1/reference/climate/series?district_id='.$this->district->id)
            ->assertOk()
            ->assertJsonPath('meta.cakupan', 'kecamatan')
            ->assertJsonPath('meta.sumber', 'era5')
            ->json('data');

        $this->assertCount(2, $data);
        $this->assertSame('2021-01', $data[1]['periode']);
        $this->assertEquals(124.0, $data[1]['hujan_mm']);
        $this->assertEquals(93.0, $data[1]['hujan_normal_mm']);
        $this->assertEquals(33, $data[1]['anomali_hujan_pct']);
        $this->assertSame(31, $data[1]['hari_hujan']);

        $this->actingAs($viewer)
            ->getJson('/api/v1/reference/climate/series?interval=harian&from=2021-01-31&to=2021-01-31&district_id='.$this->district->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.hujan_mm', 4);
    }
}
