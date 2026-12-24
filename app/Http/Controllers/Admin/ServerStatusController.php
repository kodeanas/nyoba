<?php

namespace App\Http\Controllers\Admin;

use App\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\WebBridgeDeliveryController;
use App\Http\Middleware\ResolveAdminServer;
use App\Models\MinecraftPlayer;
use App\Models\OrderDelivery;
use App\Models\Server;
use App\Services\MinecraftPlayerDirectory;
use App\Services\RankUpgrade;
use App\Services\ServerStatus;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Status koneksi plugin EvertaleWebStatistic + performa server (TPS, MSPT, uptime), sinkron pemain,
 * dan antrean pengiriman pesanan otomatis server yang sedang dikelola — khusus admin.
 */
class ServerStatusController extends Controller
{
    public function __invoke(Request $request, MinecraftPlayerDirectory $directory, RankUpgrade $rankUpgrade): View
    {
        /** @var Server $server */
        $server = $request->attributes->get(ResolveAdminServer::REQUEST_ATTRIBUTE);
        $serverStatus = ServerStatus::forServer($server);
        $waitingDeliveries = OrderDelivery::query()->forServer($server)->whereIn('status', [DeliveryStatus::Waiting, DeliveryStatus::Sent]);

        return view('admin.server-status', [
            'server' => $server,
            'serverStatus' => $serverStatus,
            'performance' => $serverStatus->performance(),
            'economy' => $serverStatus->economy(),
            'health' => $serverStatus->health(),
            'isSecretConfigured' => $server->webbridgeSecret('statistic') !== '',
            'isStoreSecretConfigured' => $server->webbridgeSecret('store') !== '',
            'pluginEndpoint' => url('/api/webbridge'),
            'playerSync' => [
                'knownCount' => $directory->knownPlayerCount($server),
                'lastFullSyncAt' => $directory->lastFullSyncAt($server),
                'isEnforcing' => $directory->isEnforcing($server),
            ],
            'rankSync' => [
                'lastSyncAt' => $rankUpgrade->lastSyncAt($server),
                'playersWithGroups' => MinecraftPlayer::query()->onServer($server)->whereNotNull('groups_reported_at')->whereJsonLength('permanent_groups', '>', 0)->count(),
            ],
            'deliveryQueue' => [
                'waitingCount' => (clone $waitingDeliveries)->count(),
                'failedCount' => OrderDelivery::query()->forServer($server)->where('status', DeliveryStatus::Failed)->count(),
                'stuckCount' => $serverStatus->isOnline()
                    ? (clone $waitingDeliveries)->where('created_at', '<', now()->subMinutes(OrderDelivery::STUCK_AFTER_MINUTES))->count()
                    : 0,
                'lastPullAt' => WebBridgeDeliveryController::lastPullAt($server),
            ],
        ]);
    }
}
