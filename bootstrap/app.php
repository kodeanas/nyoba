<?php

use App\Http\Middleware\EnforceMaintenance;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /** Di production aplikasi berada di belakang reverse proxy (Traefik Dokploy) — percayai header X-Forwarded-*. */
        $middleware->trustProxies(at: '*');

        /** Satu-satunya area yang butuh login adalah panel admin. */
        $middleware->redirectGuestsTo(fn (): string => route('admin.login'));
        $middleware->redirectUsersTo(fn (): string => route('admin.dashboard'));

        /** Notifikasi pembayaran dikirim server Midtrans/Tripay (tanpa token CSRF); keasliannya dicek lewat signature + API status. */
        /** Mode maintenance keseluruhan / per server (Global Setting). */
        $middleware->web(append: [EnforceMaintenance::class]);

        $middleware->validateCsrfTokens(except: ['pembayaran/midtrans/notifikasi', 'pembayaran/tripay/callback']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
