<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\FetchBpsReleases;
use App\Models\BpsRelease;
use App\Services\BpsWebApiClient;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class BpsWebApiIntegrationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_tanpa_kunci_job_berhenti_dengan_amannya(): void
    {
        config()->set('bps.webapi.key', '');
        Http::fake();

        (new FetchBpsReleases(2090))->handle(app(BpsWebApiClient::class));

        Http::assertNothingSent();
        $this->assertDatabaseMissing('bps_releases', ['year' => 2090]);
    }

    public function test_job_menarik_rilis_dari_webapi_ke_bps_releases(): void
    {
        config()->set('bps.webapi.key', 'kunci-uji');
        config()->set('bps.webapi.base_url', 'https://webapi.bps.go.id/v1/api');
        Http::fake([
            'webapi.bps.go.id/*' => Http::response([
                'data' => [
                    [
                        'indikator' => 'luas_panen_ha', 'komoditas' => 'padi', 'tahun' => 2090,
                        'periode' => 'Q1', 'nilai' => 1234.5, 'status' => 'ARAM', 'sumber' => 'WebAPI BPS',
                    ],
                ],
            ]),
        ]);

        (new FetchBpsReleases(2090))->handle(app(BpsWebApiClient::class));

        Http::assertSentCount(1);
        $this->assertDatabaseHas('bps_releases', [
            'indicator' => 'luas_panen_ha', 'commodity' => 'padi', 'year' => 2090,
            'period' => 'Q1', 'status' => 'ARAM',
        ]);
        $this->assertEquals(1234.5, BpsRelease::where('year', 2090)->firstOrFail()->value);
    }

    public function test_client_mengabaikan_respons_gagal(): void
    {
        config()->set('bps.webapi.key', 'kunci-uji');
        Http::fake(['webapi.bps.go.id/*' => Http::response(['message' => 'forbidden'], 403)]);

        $this->assertSame([], app(BpsWebApiClient::class)->fetchReleases(2090));
    }
}
