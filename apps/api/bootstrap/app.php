<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureAiTokenReadOnly;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withCommands()
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->statefulApi();
        $middleware->appendToGroup('api', SecurityHeaders::class);

        // Cloudflare Tunnel: cloudflared berjalan di server ini dan meneruskan request dari 127.0.0.1
        // dengan X-Forwarded-For/-Proto. Hanya proxy lokal yang dipercaya, sehingga klien LAN/internet
        // tidak bisa memalsukan IP; $request->ip() = IP asli pengguna (rate-limit login & audit log)
        // dan $request->isSecure() = true untuk akses https://jagapadi.my.id.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Aplikasi API-only: tidak ada named route "login"; tamu menerima 401 JSON,
        // bukan redirect (yang memicu RouteNotFoundException -> 500).
        $middleware->redirectGuestsTo(fn () => null);

        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'password.changed' => EnsurePasswordChanged::class,
            'ai.readonly' => EnsureAiTokenReadOnly::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Semua rute API selalu merespons error sebagai JSON (422, 401, 403, dll.),
        // bukan redirect HTML — penting untuk klien PWA/fetch yang tidak selalu
        // mengirim header Accept: application/json.
        $exceptions->shouldRenderJsonWhen(
            fn ($request) => $request->is('api/*')
        );
    })->create();
