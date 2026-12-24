<?php

namespace App\Http\Middleware;

use App\Models\Server;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman publik /{server}/...: server yang Coming Soon atau disembunyikan = 404 untuk pengunjung.
 * Admin yang login tetap bisa membukanya (dengan strip penanda) untuk menyiapkan isi sebelum dibuka.
 *
 * Parameter {server} dilepas dari route setelah ini, jadi controller tidak menerimanya; server dibaca lewat Server::current(),
 * dan route('server.*') otomatis memakai server ini.
 */
class ResolvePublicServer
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $server = Server::query()->where('slug', (string) $request->route('server'))->first();

        abort_if($server === null, Response::HTTP_NOT_FOUND);

        if (! $server->isPublic()) {
            abort_if($request->user() === null, Response::HTTP_NOT_FOUND);

            View::share('maintenanceNotice', "{$server->name} masih ".($server->is_coming_soon ? 'Coming Soon' : 'disembunyikan')
                .'. Pengunjung melihat halaman 404; kamu melihat ini karena login admin.');
        }

        Server::setCurrent($server);
        URL::defaults(['server' => $server->slug]);
        $request->route()->forgetParameter('server');

        return $next($request);
    }
}
