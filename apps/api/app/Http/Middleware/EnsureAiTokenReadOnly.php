<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Token yang diterbitkan untuk sidecar AI hanya boleh MEMBACA (GET/HEAD) pada
 * allowlist endpoint analitik yang memang dipanggil sidecar, dan tidak boleh
 * memanggil endpoint asisten AI itu sendiri (cegah rekursi).
 *
 * Allowlist ini mencegah eskalasi hak: token dibuat atas nama penanya, sehingga
 * tanpa pembatasan path seorang admin yang bertanya akan memberi sidecar akses
 * baca ke /api/users dan /api/audit-logs. Token sesi/login biasa tidak terpengaruh.
 */
final class EnsureAiTokenReadOnly
{
    /**
     * Allowlist path (pola `$request->is()`) yang boleh dibaca token sidecar AI.
     * Disusun PERSIS dari endpoint yang dipanggil apps/ai/jagapadi_ai/jagapadi_client.py
     * (konstanta ALLOWED_PATHS — perbarui keduanya bersamaan) ditambah /auth/me untuk
     * resolusi identitas token. Hanya data agregat/referensi; daftar/detail laporan mentah
     * (berisi data pribadi), users, audit-logs, notifications, dsb. sengaja TIDAK dimasukkan.
     *
     * @var list<string>
     */
    private const ALLOWED_PATTERNS = [
        'api/auth/me',
        'api/districts',
        'api/reports/metrics',
        'api/reports/pest-clusters',
        'api/phenomena/trend',
        'api/v1/phenomena/pdrb',
        'api/v1/reference/bmkg/forecast',
        'api/v1/reference/bmkg/alerts',
        'api/v1/reference/climate/series',
        'api/v1/reference/prices/items',
        'api/v1/reference/prices/series',
        'api/v1/reference/inflation/series',
        'api/v1/reference/ksa',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken && $token->name === config('ai.token_name')) {
            // 1) Sidecar hanya untuk membaca.
            if (! in_array($request->method(), ['GET', 'HEAD'], true)) {
                return response()->json([
                    'message' => 'Token asisten AI hanya untuk membaca data.',
                    'code' => 'ai_token_read_only',
                ], 403);
            }

            // 2) Rekursi ke endpoint asisten AI sendiri dilarang.
            if ($request->is('api/v1/ai/*')) {
                return response()->json([
                    'message' => 'Token asisten AI hanya untuk membaca data.',
                    'code' => 'ai_token_read_only',
                ], 403);
            }

            // 3) Hanya path pada allowlist analitik yang diizinkan.
            if (! $request->is(self::ALLOWED_PATTERNS)) {
                return response()->json([
                    'message' => 'Token asisten AI tidak berhak mengakses endpoint ini.',
                    'code' => 'ai_token_forbidden',
                ], 403);
            }
        }

        return $next($request);
    }
}
