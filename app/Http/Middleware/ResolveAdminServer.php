<?php

namespace App\Http\Middleware;

use App\Models\Server;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Menentukan server yang sedang dikelola di panel admin (pilihan "Mengelola: …" di sidebar).
 * Kategori, produk, banner promo, dan vote website semuanya dibatasi ke server ini.
 */
class ResolveAdminServer
{
    public const SESSION_KEY = 'admin_server_id';

    public const REQUEST_ATTRIBUTE = 'adminServer';

    public function handle(Request $request, Closure $next): Response
    {
        $servers = Server::query()->ordered()->get();

        $currentServer = $servers->firstWhere('id', $request->session()->get(self::SESSION_KEY))
            ?? $servers->first();

        $request->attributes->set(self::REQUEST_ATTRIBUTE, $currentServer);

        if ($currentServer !== null) {
            Server::setCurrent($currentServer);
        }

        View::share([
            'adminServers' => $servers,
            'adminServer' => $currentServer,
        ]);

        return $next($request);
    }
}
