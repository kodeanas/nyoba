<?php

namespace App\Http\Middleware;

use App\Models\Server;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mode maintenance: keseluruhan (Global Setting) atau per server (halaman /{slug-server}/..., route "server.*").
 * Admin yang login tetap melihat website (dengan strip penanda). Panel admin, callback pembayaran,
 * dan halaman pesanan pemain tetap jalan supaya pembayaran yang sedang berlangsung bisa selesai.
 */
class EnforceMaintenance
{
    /** Route yang tidak pernah diblokir maintenance. */
    private const ALWAYS_AVAILABLE = [
        'admin.*',
        'midtrans.notification',
        'tripay.callback',
        'player-heads.show',
        'legal.show',
        '*.orders.index',
        '*.orders.show',
        '*.orders.status',
    ];

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = (string) $request->route()?->getName();

        if ($routeName === '' || Str::is(self::ALWAYS_AVAILABLE, $routeName)) {
            return $next($request);
        }

        $maintenance = $this->activeMaintenance($request, $routeName);

        if ($maintenance === null) {
            return $next($request);
        }

        if ($request->user() !== null) {
            View::share('maintenanceNotice', $maintenance['server'] === null
                ? 'Mode maintenance keseluruhan aktif. Pengunjung melihat halaman maintenance; kamu melihat ini karena login admin.'
                : "Maintenance {$maintenance['server']->name} aktif. Pengunjung melihat halaman maintenance; kamu melihat ini karena login admin.");

            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $maintenance['message']], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return response()->view('maintenance', $maintenance, Response::HTTP_SERVICE_UNAVAILABLE);
    }

    /**
     * @return array{server: Server|null, message: string, until: string|null}|null
     */
    private function activeMaintenance(Request $request, string $routeName): ?array
    {
        if (Setting::get(Setting::MAINTENANCE_ENABLED) === '1') {
            return [
                'server' => null,
                'message' => Setting::get(Setting::MAINTENANCE_MESSAGE) ?? 'Website Evertale Network sedang dalam perbaikan. Coba lagi beberapa saat lagi ya!',
                'until' => Setting::get(Setting::MAINTENANCE_UNTIL),
            ];
        }

        $server = str_starts_with($routeName, 'server.')
            ? Server::query()->where('slug', (string) $request->route('server'))->first()
            : null;

        if ($server === null || ! $server->is_maintenance) {
            return null;
        }

        return [
            'server' => $server,
            'message' => $server->maintenance_message ?: "{$server->name} sedang dalam perbaikan. Coba lagi beberapa saat lagi ya!",
            'until' => $server->maintenance_until,
        ];
    }
}
