<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ExtFetchRun;
use App\Models\ExtPriceObservation;
use App\Models\ExtPriceSnapshot;
use App\Models\User;
use App\Services\Siskaperbapo\SiskaperbapoParser;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class SiskaperbapoTest extends TestCase
{
    use DatabaseTransactions;

    private const KAB = 'ujikab';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'siskaperbapo.base_url' => 'https://siska.test',
            'siskaperbapo.request_delay_ms' => 0,
            'siskaperbapo.retry_base_ms' => 0,
            'siskaperbapo.retries' => 1,
        ]);
        Storage::fake('local');
    }

    private function fixture(string $date): string
    {
        return (string) file_get_contents(base_path("tests/Fixtures/siskaperbapo/konsumen-jember-{$date}.html"));
    }

    /** Ganti tanggal pada judul fixture agar cocok dengan tanggal yang diminta. */
    private function fixtureFor(string $date): string
    {
        return (string) preg_replace('/Tanggal\s+\d{4}-\d{2}-\d{2}/', 'Tanggal '.$date, $this->fixture('2018-01-15'));
    }

    public function test_pengurai_membaca_tanggal_pasar_dan_harga(): void
    {
        $parser = new SiskaperbapoParser;

        $old = $parser->parseConsumer($this->fixture('2018-01-15'));
        $this->assertSame('2018-01-15', $old['tanggal']);
        $this->assertSame(['Pasar Tegal Besar', 'Pasar Kreongan', 'Pasar Tanjung'], $old['pasar']);
        $byId = collect($old['items'])->keyBy('id');
        $this->assertSame(10000.0, $byId[4]['harga']);          // Beras Medium
        $this->assertSame(9666.0, $byId[4]['harga_kemarin']);
        $this->assertSame('BERAS', $byId[4]['kelompok']);
        $this->assertSame('kg', $byId[4]['satuan']);
        $this->assertArrayNotHasKey(92, $byId->all());           // harga 0 = tidak ada data, dilewati

        $new = $parser->parseConsumer($this->fixture('2026-11-19'));
        $this->assertSame('2026-11-19', $new['tanggal']);
        $this->assertCount(5, $new['pasar']);
        $this->assertSame(12060.0, collect($new['items'])->keyBy('id')[4]['harga']);
    }

    public function test_format_harga_indonesia(): void
    {
        $this->assertSame(14880.0, SiskaperbapoParser::price(' 14.880 '));
        $this->assertSame(12.5, SiskaperbapoParser::price('12,5'));
        $this->assertNull(SiskaperbapoParser::price('0'));
        $this->assertNull(SiskaperbapoParser::price('-'));
        $this->assertNull(SiskaperbapoParser::price(''));
    }

    public function test_perintah_menyimpan_harga_snapshot_dan_html_mentah(): void
    {
        Http::fake(fn ($request) => Http::response($this->fixtureFor((string) $request['tanggal'])));

        Artisan::call('ext:siskaperbapo', ['--from' => '2020-03-01', '--to' => '2020-03-02', '--kabkota' => self::KAB]);

        $this->assertSame(2, ExtPriceSnapshot::where('kabkota', self::KAB)->where('status', 'ok')->count());
        $medium = ExtPriceObservation::where('kabkota', self::KAB)->where('date', '2020-03-01')->where('source_item_id', 4)->first();
        $this->assertSame(10000.0, $medium->price);
        $this->assertSame('beras_medium', $medium->kode);
        $this->assertSame('padi', $medium->commodity);
        Storage::disk('local')->assertExists('ext/siskaperbapo/'.self::KAB.'/2020/2020-03-01.html.gz');

        $run = ExtFetchRun::where('source', 'siskaperbapo')->latest('id')->first();
        $this->assertSame('selesai', $run->status);
        $this->assertSame(2, $run->ok);
    }

    public function test_backfill_melewati_tanggal_tersimpan_kecuali_force(): void
    {
        Http::fake(fn ($request) => Http::response($this->fixtureFor((string) $request['tanggal'])));
        $args = ['--from' => '2020-03-01', '--to' => '2020-03-03', '--kabkota' => self::KAB];

        Artisan::call('ext:siskaperbapo', $args);
        Http::assertSentCount(3);

        Artisan::call('ext:siskaperbapo', $args);
        Http::assertSentCount(3); // tidak ada permintaan baru
        $this->assertSame(3, ExtFetchRun::where('source', 'siskaperbapo')->latest('id')->first()->skipped);

        Artisan::call('ext:siskaperbapo', $args + ['--force' => true]);
        Http::assertSentCount(6);
        $this->assertSame(59, ExtPriceObservation::where('kabkota', self::KAB)->where('date', '2020-03-02')->count());
    }

    public function test_tanggal_respons_tidak_cocok_dicatat_kosong(): void
    {
        Http::fake(fn () => Http::response($this->fixture('2018-01-15')));

        Artisan::call('ext:siskaperbapo', ['--from' => '2019-06-01', '--to' => '2019-06-01', '--kabkota' => self::KAB]);

        $snap = ExtPriceSnapshot::where('kabkota', self::KAB)->where('date', '2019-06-01')->first();
        $this->assertSame('kosong', $snap->status);
        $this->assertSame(0, ExtPriceObservation::where('kabkota', self::KAB)->count());
    }

    public function test_endpoint_deret_bulanan_dan_harian_dengan_atribusi(): void
    {
        Http::fake(fn ($request) => Http::response($this->fixtureFor((string) $request['tanggal'])));
        Artisan::call('ext:siskaperbapo', ['--from' => '2020-03-30', '--to' => '2020-04-01', '--kabkota' => self::KAB]);
        // Ubah satu harga agar rata-rata bulanan teruji.
        ExtPriceObservation::where('kabkota', self::KAB)->where('date', '2020-03-31')->where('source_item_id', 4)->update(['price' => 11000]);

        $viewer = User::where('email', 'statistisi@jagapadi.test')->firstOrFail();

        $monthly = $this->actingAs($viewer)
            ->getJson('/api/v1/reference/prices/series?kode=beras_medium&kabkota='.self::KAB)
            ->assertOk()
            ->assertJsonPath('meta.sumber', 'SISKAPERBAPO')
            ->assertJsonPath('meta.interval', 'bulanan')
            ->json('data');
        $this->assertSame('2020-03', $monthly[0]['periode']);
        $this->assertEquals(10500, $monthly[0]['harga']);
        $this->assertSame(2, $monthly[0]['jumlah_hari']);
        $this->assertSame('2020-04', $monthly[1]['periode']);

        $this->actingAs($viewer)
            ->getJson('/api/v1/reference/prices/series?item_id=4&interval=harian&from=2020-04-01&kabkota='.self::KAB)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.harga', 10000);

        $this->actingAs($viewer)
            ->getJson('/api/v1/reference/prices/items?kabkota='.self::KAB)
            ->assertOk()
            ->assertJsonCount(59, 'data');

        $this->actingAs($viewer)->getJson('/api/v1/reference/prices/series')->assertUnprocessable();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/reference/prices/series?kode=beras_medium')->assertUnauthorized();
    }

    public function test_berhenti_setelah_kegagalan_beruntun(): void
    {
        Http::fake(fn () => Http::response('down', 503));

        $code = Artisan::call('ext:siskaperbapo', [
            '--from' => '2020-01-01', '--to' => '2020-01-31', '--kabkota' => self::KAB, '--max-failures' => 2,
        ]);

        $this->assertSame(1, $code);
        $run = ExtFetchRun::where('source', 'siskaperbapo')->latest('id')->first();
        $this->assertSame('gagal', $run->status);
        $this->assertSame(2, $run->failed);
        $this->assertSame(2, ExtPriceSnapshot::where('kabkota', self::KAB)->where('status', 'gagal')->count());
    }
}
