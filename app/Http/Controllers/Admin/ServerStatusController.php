<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ServerStatus;
use Illuminate\View\View;

/**
 * Status koneksi plugin EvertaleWebStatistic + performa server (TPS, MSPT, uptime) — khusus admin.
 */
class ServerStatusController extends Controller
{
    public function __invoke(ServerStatus $serverStatus): View
    {
        return view('admin.server-status', [
            'serverStatus' => $serverStatus,
            'performance' => $serverStatus->performance(),
            'economy' => $serverStatus->economy(),
            'health' => $serverStatus->health(),
            'isSecretConfigured' => filled(config('services.webbridge.secret')),
            'pluginEndpoint' => url('/api/webbridge'),
        ]);
    }
}
