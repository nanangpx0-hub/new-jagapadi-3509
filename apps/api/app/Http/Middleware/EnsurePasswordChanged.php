<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengaman akun untuk seluruh API terautentikasi:
 * 1. Tolak akun nonaktif (`is_active = false`).
 * 2. Tolak akun berstatus wajib ganti kata sandi (`must_change_password = true`)
 *    kecuali rute profil yang diperlukan untuk mengganti sandi (me, logout,
 *    change-password, theme).
 */
final class EnsurePasswordChanged
{
    /** Rute yang tetap boleh diakses selama kata sandi belum diganti. */
    private const ALLOWED_ROUTES = [
        'auth.me',
        'auth.logout',
        'auth.change-password',
        'auth.theme',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->is_active) {
            return response()->json([
                'message' => 'Akun Anda dinonaktifkan. Hubungi administrator.',
                'code' => 'account_deactivated',
            ], 403);
        }

        if ($user instanceof User
            && $user->must_change_password
            && ! $request->routeIs(...self::ALLOWED_ROUTES)) {
            return response()->json([
                'message' => 'Anda wajib mengganti kata sandi sebelum melanjutkan.',
                'code' => 'password_change_required',
            ], 403);
        }

        return $next($request);
    }
}
