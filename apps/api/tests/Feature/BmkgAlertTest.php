<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\BmkgAlert;
use App\Models\District;
use App\Models\User;
use App\Services\BmkgAlertClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BmkgAlertTest extends TestCase
{
    use DatabaseTransactions;

    private const IN = 'CJT20991119999';

    private const OUT = 'CJT20991119006';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'bmkg.alerts.rss_url' => 'https://bmkg.test/alerts/nowcast/id',
            'bmkg.alerts.request_delay_ms' => 0,
        ]);
        Cache::forget('bmkg_alert_seen_'.self::OUT);
        Cache::forget('bmkg_alert_seen_'.self::IN);
        BmkgAlert::query()->delete();
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(base_path("tests/Fixtures/bmkg/{$name}"));
    }

    /** CAP fixture dengan waktu berlaku digeser agar masih aktif. */
    private function cap(string $name): string
    {
        $from = now('Asia/Jakarta')->subMinutes(30)->format('Y-m-d\TH:i:sP');
        $to = now('Asia/Jakarta')->addHours(2)->format('Y-m-d\TH:i:sP');

        return (string) preg_replace(
            ['#<effective>[^<]+</effective>#', '#<expires>[^<]+</expires>#'],
            ["<effective>{$from}</effective>", "<expires>{$to}</expires>"],
            $this->fixture($name)
        );
    }

    private function fakeFeed(): void
    {
        $rss = '<?xml version="1.0"?><rss version="2.0"><channel><title>x</title>'
            .'<item><title>Hujan Lebat di Jawa Timur</title><link>https://bmkg.test/alerts/nowcast/id/'.self::IN.'_alert.xml</link></item>'
            .'<item><title>Hujan Lebat di Jawa Timur</title><link>https://bmkg.test/alerts/nowcast/id/'.self::OUT.'_alert.xml</link></item>'
            .'<item><title>Hujan Lebat di Sulawesi Barat</title><link>https://bmkg.test/alerts/nowcast/id/CSK20991119009_alert.xml</link></item>'
            .'</channel></rss>';
        Http::fake([
            'bmkg.test/alerts/nowcast/id/'.self::IN.'_alert.xml' => Http::response($this->cap('cap-jatim-kaliwates.xml')),
            'bmkg.test/alerts/nowcast/id/'.self::OUT.'_alert.xml' => Http::response($this->cap('cap-jatim-ngawi.xml')),
            'bmkg.test/alerts/nowcast/id' => Http::response($rss),
            '*' => Http::response('', 404),
        ]);
    }

    public function test_pengurai_cap_menghasilkan_poligon_wkt_lon_lat(): void
    {
        $cap = app(BmkgAlertClient::class)->parseCap($this->fixture('cap-jatim-ngawi.xml'));

        $this->assertSame('Hujan Lebat dan Petir', $cap['event']);
        $this->assertSame('Moderate', $cap['severity']);
        $this->assertCount(14, $cap['polygons_wkt']);
        $this->assertStringStartsWith('((111.168 -7.439, ', $cap['polygons_wkt'][0]);
    }

    public function test_hanya_peringatan_yang_mengenai_jember_disimpan_dan_dinotifikasikan(): void
    {
        // Cari via kode wilayah BPS (stabil); nama bisa berubah kapitalisasi setelah bps:import-mfd.
        $kaliwates = District::where('code', '3509710')->firstOrFail();
        $petugas = User::where('email', 'petugas@jagapadi.test')->firstOrFail();
        $petugas->update(['assigned_district_id' => $kaliwates->id]);
        $this->fakeFeed();

        Artisan::call('bmkg:fetch-alerts');

        $this->assertSame(1, BmkgAlert::count());
        $alert = BmkgAlert::with('districts')->firstOrFail();
        $this->assertSame(self::IN, $alert->cap_code);
        $this->assertContains($kaliwates->id, $alert->districts->pluck('id')->all());
        // Provinsi lain tidak pernah diunduh detailnya.
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'CSK20991119009'));

        $notif = AppNotification::where('user_id', $petugas->id)->where('type', 'bmkg_peringatan')->latest('id')->first();
        $this->assertNotNull($notif);
        $this->assertStringContainsString($kaliwates->name, $notif->body);

        // Jalankan ulang: tidak ada unduhan detail atau notifikasi ganda.
        $before = AppNotification::where('type', 'bmkg_peringatan')->count();
        Artisan::call('bmkg:fetch-alerts');
        $this->assertSame($before, AppNotification::where('type', 'bmkg_peringatan')->count());
        Http::assertSentCount(4); // RSS 2x + detail 2 CAP Jatim hanya pada putaran pertama
    }

    public function test_endpoint_peringatan_aktif(): void
    {
        $this->fakeFeed();
        Artisan::call('bmkg:fetch-alerts', ['--no-notify' => true]);
        $viewer = User::where('email', 'viewer@jagapadi.test')->firstOrFail();

        $this->actingAs($viewer)->getJson('/api/v1/reference/bmkg/alerts')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.aktif', true)
            ->assertJsonPath('data.0.kejadian', 'Hujan Lebat dan Petir')
            ->assertJsonPath('meta.sumber', 'BMKG');

        BmkgAlert::query()->update(['expires_at' => now()->subHour()]);
        $this->actingAs($viewer)->getJson('/api/v1/reference/bmkg/alerts')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($viewer)->getJson('/api/v1/reference/bmkg/alerts?riwayat=1')->assertOk()->assertJsonCount(1, 'data');
    }
}
