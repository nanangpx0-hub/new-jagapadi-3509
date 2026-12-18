<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BpsIndicatorValue;
use App\Models\ExtFetchRun;
use App\Models\User;
use App\Services\BpsDynamicTableClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BpsInflationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'bps.webapi.base_url' => 'https://bps.test/v1/api',
            'bps.webapi.key' => 'kunciuji123',
            'bps.webapi.request_delay_ms' => 0,
            'bps.webapi.resolve' => [],
            'bps.inflasi.domain' => '9999',
            'bps.inflasi.var_ids' => [55],
        ]);
    }

    /** Respons tabel dinamis BPS tiruan: var 55, baris Jember, bulan 1–2 + tahunan. */
    private function dataPayload(int $year, float $jan, float $feb): array
    {
        $th = (string) ($year - 1900);

        return [
            'status' => 'OK',
            'data-availability' => 'available',
            'var' => [['val' => 55, 'label' => 'Inflasi Year on Year Kabupaten Jember', 'unit' => 'Persen']],
            'turvar' => [['val' => 0, 'label' => 'Tidak ada']],
            'labelvervar' => 'Kabupaten/Kota',
            'vervar' => [['val' => 3509, 'label' => 'Jember']],
            'tahun' => [['val' => (int) $th, 'label' => (string) $year]],
            'turtahun' => [['val' => 1, 'label' => 'Januari'], ['val' => 2, 'label' => 'Februari'], ['val' => 13, 'label' => 'Tahunan']],
            'datacontent' => [
                "3509550{$th}1" => $jan,
                "3509550{$th}2" => $feb,
                "3509550{$th}13" => 2.29,
            ],
        ];
    }

    public function test_pengurai_datacontent_bps(): void
    {
        Http::fake(['bps.test/*' => Http::response($this->dataPayload(2023, 3.1, 2.9))]);

        $result = app(BpsDynamicTableClient::class)->variableData('9999', 55, 2023);

        $this->assertSame('Inflasi Year on Year Kabupaten Jember', $result['var']['label']);
        $this->assertCount(3, $result['rows']);
        $this->assertSame(['vervar' => '3509', 'vervar_label' => 'Jember', 'turvar' => '0', 'turvar_label' => 'Tidak ada',
            'year' => 2023, 'period' => 1, 'period_label' => 'Januari', 'value' => 3.1], $result['rows'][0]);
        Http::assertSent(fn ($r) => str_contains($r->url(), '/domain/9999/var/55/th/123/key/kunciuji123/'));
    }

    public function test_pencarian_variabel_dan_pesan_galat_bps(): void
    {
        Http::fakeSequence('bps.test/*')
            ->push(['status' => 'OK', 'data-availability' => 'available', 'data' => [
                ['page' => 1, 'pages' => 1, 'total' => 2],
                [['var_id' => 55, 'title' => 'Inflasi YoY', 'unit' => 'Persen', 'sub_name' => 'Harga Konsumen'],
                    ['var_id' => 56, 'title' => 'IHK', 'unit' => 'Indeks', 'sub_name' => 'Harga Konsumen']],
            ]])
            ->push(['status' => 'Error', 'message' => 'Invalid parameter: key must be alphanumeric only.'], 400);

        $vars = app(BpsDynamicTableClient::class)->searchVariables('9999', 'inflasi');
        $this->assertSame([55, 56], array_column($vars, 'var_id'));

        $this->expectExceptionMessage('key must be alphanumeric only');
        app(BpsDynamicTableClient::class)->searchVariables('9999', 'ihk');
    }

    public function test_perintah_menyimpan_inflasi_dengan_tahun_dasar_dan_endpoint(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), '/th/119/')) {
                return Http::response($this->dataPayload(2019, 2.5, 2.4));
            }
            if (str_contains($request->url(), '/th/124/')) {
                return Http::response($this->dataPayload(2024, 2.2, 2.22));
            }

            return Http::response(['status' => 'OK', 'data-availability' => 'list-not-available']);
        });

        Artisan::call('bps:inflasi', ['--from' => 2019, '--to' => 2024]);

        $rows = BpsIndicatorValue::where('domain', '9999')->orderBy('year')->orderBy('period')->get();
        $this->assertCount(6, $rows);
        $this->assertSame(2012, $rows->firstWhere('year', 2019)->base_year);
        $this->assertSame(2022, $rows->firstWhere('year', 2024)->base_year);
        $run = ExtFetchRun::where('source', 'bps_inflasi')->latest('id')->first();
        $this->assertSame(2, $run->ok);
        $this->assertSame(4, $run->empty);

        $viewer = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();
        $series = $this->actingAs($viewer)->getJson('/api/v1/reference/inflation/series')
            ->assertOk()
            ->assertJsonPath('meta.sumber', 'BPS')
            ->json('data');
        $this->assertCount(1, $series);
        $this->assertSame('Jember', $series[0]['baris']);
        $this->assertSame(['2019-01', '2019-02', '2024-01', '2024-02'], array_column($series[0]['titik'], 'periode'));

        $annual = $this->actingAs($viewer)->getJson('/api/v1/reference/inflation/series?tahunan=1')->json('data.0.titik');
        $this->assertSame(['2019', '2024'], array_column($annual, 'periode'));
    }

    public function test_tanpa_kunci_perintah_dilewati_dengan_aman(): void
    {
        config(['bps.webapi.key' => '']);
        Http::fake();

        $this->assertSame(0, Artisan::call('bps:inflasi'));
        Http::assertNothingSent();
    }
}
