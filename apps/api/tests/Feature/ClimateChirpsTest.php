<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ClimateDaily;
use App\Models\District;
use App\Models\ExtFetchRun;
use App\Models\Sls;
use App\Models\User;
use App\Services\ClimateServClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class ClimateChirpsTest extends TestCase
{
    use DatabaseTransactions;

    private District $district;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'climate.chirps.url' => 'https://cs.test/api',
            'climate.chirps.poll_interval_ms' => 0,
            'climate.chirps.request_delay_ms' => 0,
        ]);
        // Kecamatan yang punya poligon SLS.
        $this->district = District::whereIn('id', Sls::whereNotNull('geom')->select('district_id'))->orderBy('code')->firstOrFail();
        ClimateDaily::where('district_id', $this->district->id)->where('source', 'chirps')->delete();
    }

    private function fakeClimateServ(int $progressCalls = 2): void
    {
        $progress = 0;
        Http::fake(function ($request) use (&$progress, $progressCalls) {
            $url = $request->url();
            if (str_contains($url, 'submitDataRequest')) {
                return Http::response(['job-123']);
            }
            if (str_contains($url, 'getDataRequestProgress')) {
                $progress++;

                return Http::response([$progress >= $progressCalls ? 100.0 : 50.0]);
            }

            return Http::response(['data' => [
                ['year' => 2020, 'month' => 1, 'day' => 1, 'date' => '01/01/2020', 'value' => ['avg' => 12.345]],
                ['year' => 2020, 'month' => 1, 'day' => 2, 'date' => '01/02/2020', 'value' => ['avg' => -9999]],
                ['year' => 2020, 'month' => 1, 'day' => 3, 'date' => '01/03/2020', 'value' => ['avg' => 0.0]],
            ]]);
        });
    }

    public function test_klien_menunggu_progres_dan_membuang_nilai_tanpa_data(): void
    {
        $this->fakeClimateServ(3);

        $series = app(ClimateServClient::class)->chirpsDailyAverage('{"type":"Polygon","coordinates":[]}', '2020-01-01', '2020-01-03');

        $this->assertSame(['2020-01-01' => 12.345, '2020-01-03' => 0.0], $series);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'submitDataRequest')
            && $r['begintime'] === '01/01/2020' && (int) $r['operationtype'] === 5 && (int) $r['intervaltype'] === 0);
    }

    public function test_progres_negatif_menjadi_galat(): void
    {
        Http::fake(fn ($r) => str_contains($r->url(), 'submitDataRequest')
            ? Http::response(['job-x'])
            : Http::response([-1]));

        $this->expectException(RuntimeException::class);
        app(ClimateServClient::class)->chirpsDailyAverage('{}', '2020-01-01', '2020-01-02');
    }

    public function test_perintah_mengirim_poligon_kecamatan_dan_menyimpan_curah_hujan(): void
    {
        $this->fakeClimateServ();

        Artisan::call('ext:climate-chirps', ['--district' => $this->district->id, '--from' => '2020-01-01', '--to' => '2020-01-03']);

        Http::assertSent(function ($r) {
            if (! str_contains($r->url(), 'submitDataRequest')) {
                return false;
            }
            $geo = json_decode((string) $r['geometry'], true);

            return in_array($geo['type'] ?? null, ['Polygon', 'MultiPolygon'], true);
        });
        $rows = ClimateDaily::where('district_id', $this->district->id)->where('source', 'chirps')->orderBy('date')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(12.35, $rows[0]->rain_mm);
        $this->assertNull($rows[0]->t_max_c);
        $this->assertSame('selesai', ExtFetchRun::where('source', 'chirps')->latest('id')->value('status'));

        // Endpoint menerima sumber chirps dengan atribusinya.
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $this->actingAs($viewer)
            ->getJson('/api/v1/reference/climate/series?source=chirps&interval=harian&from=2020-01-01&to=2020-01-03&district_id='.$this->district->id)
            ->assertOk()
            ->assertJsonPath('meta.sumber', 'chirps')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.hujan_mm', 12.4);
        $this->assertStringContainsString('CHIRPS', (string) $this->actingAs($viewer)
            ->getJson('/api/v1/reference/climate/series?source=chirps&district_id='.$this->district->id)
            ->json('meta.atribusi'));
    }
}
