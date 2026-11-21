<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Token yang diterbitkan untuk sidecar AI hanya boleh MEMBACA (GET/HEAD) dan
 * tidak boleh memanggil endpoint asisten AI itu sendiri (cegah rekursi).
 * Token sesi/login biasa tidak terpengaruh.
 */
final class EnsureAiTokenReadOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken && $token->name === config('ai.token_name')) {
            if (! in_array($request->method(), ['GET', 'HEAD'], true) || $request->is('api/v1/ai/*')) {
                return response()->json([
                    'message' => 'Token asisten AI hanya untuk membaca data.',
                    'code' => 'ai_token_read_only',
                ], 403);
            }
        }

        return $next($request);
    }
}
