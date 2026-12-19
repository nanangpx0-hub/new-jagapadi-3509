<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class TrustedProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/client-info', fn (Request $request) => response()->json([
            'ip' => $request->ip(),
            'secure' => $request->isSecure(),
        ]));
    }

    public function test_request_dari_cloudflared_lokal_memakai_ip_dan_skema_asli(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
            ->getJson('http://localhost/_test/client-info')
            ->assertOk()
            ->assertJson(['ip' => '203.0.113.7', 'secure' => true]);
    }

    public function test_header_forwarded_dari_klien_lain_diabaikan(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.50'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])
            ->getJson('http://localhost/_test/client-info')
            ->assertOk()
            ->assertJson(['ip' => '192.168.1.50', 'secure' => false]);
    }
}
