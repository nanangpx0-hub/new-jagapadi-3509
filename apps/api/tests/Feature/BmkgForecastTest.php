<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BmkgFetchRun;
use App\Models\BmkgForecast;
use App\Models\User;
use App\Models\Village;
use App\Services\BmkgClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class BmkgForecastTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'bmkg.request_delay_ms' => 0,
            'bmkg.retry_base_ms' => 0,
            'bmkg.retries' => 2,
            'bmkg.forecast_url' => 'https://bmkg.test/prakiraan-cuaca',
        ]);
        // Isolasi dari data BMKG sungguhan di database (dibatalkan di akhir test).
        BmkgForecast::query()->delete();
        BmkgFetchRun::query()->delete();
    }

    /** @return array<string, mixed> */
    private function payload(string $adm4, string $startUtc, array $descs = ['Hujan Ringan', 'Hujan Lebat'], float $tp = 2.5): array
    {
        $slots = [];
        $t = Carbon::parse($startUtc, 'UTC');
        foreach ($descs as $i => $desc) {
            $slots[] = [
                'datetime' => $t->copy()->addHours(3 * $i)->format('Y-m-d\TH:i:s\Z'),
                't' => 25 + $i,
                'tcc' => 90,
                'tp' => $tp,
                'weather' => 61,
                'weather_desc' => $desc,
                'wd' => 'SW',
                'ws' => 3.6,
                'hu' => 95,
                'analysis_date' => $t->copy()->startOfDay()->format('Y-m-d\TH:i:s'),
            ];
        }

        return ['data' => [['lokasi' => ['adm4' => $adm4], 'cuaca' => [$slots]]]];
    }

    public function test_klien_mengurai_slot_dan_404_menjadi_null(): void
    {
        Http::fake([
            'bmkg.test/*adm4=35.09.01.2001*' => Http::response($this->payload('35.09.01.2001', '2026-11-20 00:00:00')),
            'bmkg.test/*' => Http::response(['error' => 'Data cuaca tidak ditemukan'], 404),
        ]);

        $client = app(BmkgClient::class);
        $slots = $client->forecast('35.09.01.2001');

        $this->assertCount(2, $slots);
        $this->assertSame('2026-11-20 00:00:00', $slots[0]['valid_at']->format('Y-m-d H:i:s'));
        $this->assertSame(2.5, $slots[0]['tp_mm']);
        $this->assertSame('Hujan Lebat', $slots[1]['weather_desc']);
        $this->assertNull($client->forecast('35.09.99.9999'));
    }

    public function test_klien_mencoba_ulang_saat_429_lalu_gagal_jelas(): void
    {
        Http::fakeSequence('bmkg.test/*')
            ->push([], 429)
            ->push($this->payload('35.09.01.2001', '2026-11-20 00:00:00'));
        $this->assertCount(2, app(BmkgClient::class)->forecast('35.09.01.2001'));

        Http::fake(['bmkg.test/*' => Http::response([], 503)]);
        $this->expectException(RuntimeException::class);
        app(BmkgClient::class)->forecast('35.09.01.2001');
    }

    public function test_perintah_menyimpan_prakiraan_dan_menimpa_slot_yang_sama(): void
    {
        $villages = Village::whereNotNull('kemendagri_code')->orderBy('code')->limit(2)->get();
        $tp = 1.0;
        Http::fake(function ($request) use (&$tp) {
            return Http::response(
                $this->payload((string) $request['adm4'], now()->utc()->startOfHour()->toDateTimeString(), ['Berawan', 'Hujan Ringan'], $tp)
            );
        });

        Artisan::call('bmkg:fetch-forecasts', ['--limit' => 2]);
        $this->assertSame(4, BmkgForecast::whereIn('village_id', $villages->pluck('id'))->count());

        // Penarikan ulang dengan nilai baru menimpa, bukan menggandakan.
        $tp = 9.0;
        Artisan::call('bmkg:fetch-forecasts', ['--limit' => 2]);

        $this->assertSame(4, BmkgForecast::whereIn('village_id', $villages->pluck('id'))->count());
        $this->assertSame(9.0, BmkgForecast::where('village_id', $villages[0]->id)->first()->tp_mm);

        $run = BmkgFetchRun::latest('id')->first();
        $this->assertSame('selesai', $run->status);
        $this->assertSame(2, $run->villages_ok);
        // Waktu analisis BMKG (UTC) harus tersimpan tanpa bergeser zona waktu.
        $slot = BmkgForecast::where('village_id', $villages[0]->id)->first();
        $this->assertTrue($run->analysis_at->equalTo($slot->analysis_at));
        $this->assertSame(0, $run->analysis_at->copy()->utc()->hour);
    }

    public function test_perintah_mencatat_desa_tidak_ditemukan_sebagai_sebagian(): void
    {
        $first = Village::whereNotNull('kemendagri_code')->orderBy('code')->first();
        Http::fake(fn ($request) => (string) $request['adm4'] === $first->kemendagri_code
            ? Http::response(['error' => 'tidak ditemukan'], 404)
            : Http::response($this->payload((string) $request['adm4'], now()->utc()->toDateTimeString())));

        Artisan::call('bmkg:fetch-forecasts', ['--limit' => 2]);

        $run = BmkgFetchRun::latest('id')->first();
        $this->assertSame('sebagian', $run->status);
        $this->assertSame(1, $run->villages_not_found);
        $this->assertStringContainsString((string) $first->kemendagri_code, (string) $run->message);
    }

    public function test_endpoint_meringkas_per_kecamatan_dengan_atribusi(): void
    {
        $village = Village::whereNotNull('kemendagri_code')->orderBy('code')->firstOrFail();
        $start = Carbon::now('Asia/Jakarta')->startOfDay()->addHours(9)->utc(); // 09.00 WIB hari ini
        foreach ([[0, 'Hujan Ringan', 2.0], [3, 'Hujan Lebat', 10.0]] as [$h, $desc, $tp]) {
            BmkgForecast::create([
                'district_id' => $village->district_id,
                'village_id' => $village->id,
                'adm4' => $village->kemendagri_code,
                'valid_at' => $start->copy()->addHours($h)->setTimezone((string) config('app.timezone')),
                't_c' => 26,
                'hu_pct' => 90,
                'tp_mm' => $tp,
                'weather_desc' => $desc,
                'fetched_at' => now(),
            ]);
        }
        BmkgFetchRun::create(['started_at' => now(), 'finished_at' => now(), 'status' => 'selesai']);

        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();
        $response = $this->actingAs($viewer)->getJson('/api/v1/reference/bmkg/forecast?district_id='.$village->district_id)
            ->assertOk()
            ->assertJsonPath('meta.sumber', 'BMKG')
            ->assertJsonPath('meta.kedaluwarsa', false);

        $day = $response->json('data.0.hari.0');
        $this->assertSame(Carbon::now('Asia/Jakarta')->toDateString(), $day['tanggal']);
        $this->assertEquals(12.0, $day['hujan_rata_mm']);
        $this->assertSame(1, $day['desa_hujan_lebat']);
        $this->assertSame($village->name, $day['desa_hujan_maks']);
    }

    public function test_endpoint_butuh_login(): void
    {
        $this->getJson('/api/v1/reference/bmkg/forecast')->assertUnauthorized();
    }
}
