<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengaman sementara panel admin: HTTP Basic Auth dengan ADMIN_USERNAME / ADMIN_PASSWORD.
 * Percobaan gagal dibatasi per IP supaya password tidak bisa ditebak beruntun.
 */
class ProtectAdminPanel
{
    public const MAX_FAILED_ATTEMPTS = 10;

    public const LOCKOUT_SECONDS = 600;

    public function handle(Request $request, Closure $next): Response
    {
        $password = (string) config('admin.password');

        if ($password === '') {
            abort_if(app()->isProduction(), Response::HTTP_FORBIDDEN, 'Panel admin belum diberi password (ADMIN_PASSWORD).');

            return $next($request);
        }

        $throttleKey = 'admin-panel-login:'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_FAILED_ATTEMPTS)) {
            abort(Response::HTTP_TOO_MANY_REQUESTS, 'Terlalu banyak percobaan login. Coba lagi nanti.');
        }

        $hasValidCredentials = hash_equals((string) config('admin.username'), (string) $request->getUser())
            && hash_equals($password, (string) $request->getPassword());

        if (! $hasValidCredentials) {
            if ($request->getUser() !== null) {
                RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);
            }

            return response('Butuh login admin.', Response::HTTP_UNAUTHORIZED, [
                'WWW-Authenticate' => 'Basic realm="Evertale Admin", charset="UTF-8"',
            ]);
        }

        RateLimiter::clear($throttleKey);

        return $next($request);
    }
}
