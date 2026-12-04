<?php

namespace App\Http\Controllers\Admin;

use App\DeliveryStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\WebBridgeDeliveryController;
use App\Models\MinecraftPlayer;
use App\Models\OrderDelivery;
use App\Services\MinecraftPlayerDirectory;
use App\Services\RankUpgrade;
use App\Services\ServerStatus;
use Illuminate\View\View;

/**
 * Status koneksi plugin EvertaleWebStatistic + performa server (TPS, MSPT, uptime), sinkron pemain,
 * dan antrean pengiriman pesanan otomatis — khusus admin.
 */
class ServerStatusController extends Controller
{
    public function __invoke(ServerStatus $serverStatus, MinecraftPlayerDirectory $directory, RankUpgrade $rankUpgrade): View
    {
        $waitingDeliveries = OrderDelivery::query()->whereIn('status', [DeliveryStatus::Waiting, DeliveryStatus::Sent]);

        return view('admin.server-status', [
            'serverStatus' => $serverStatus,
            'performance' => $serverStatus->performance(),
            'economy' => $serverStatus->economy(),
            'health' => $serverStatus->health(),
            'isSecretConfigured' => filled(config('services.webbridge.secret')),
            'isStoreSecretConfigured' => filled(config('services.webbridge.store_secret')),
            'pluginEndpoint' => url('/api/webbridge'),
            'playerSync' => [
                'knownCount' => $directory->knownPlayerCount(),
                'lastFullSyncAt' => $directory->lastFullSyncAt(),
                'isEnforcing' => $directory->isEnforcing(),
            ],
            'rankSync' => [
                'lastSyncAt' => $rankUpgrade->lastSyncAt(),
                'playersWithGroups' => MinecraftPlayer::query()->whereNotNull('groups_reported_at')->whereNotNull('permanent_groups')->where('permanent_groups', '!=', '[]')->count(),
            ],
            'deliveryQueue' => [
                'waitingCount' => (clone $waitingDeliveries)->count(),
                'failedCount' => OrderDelivery::query()->where('status', DeliveryStatus::Failed)->count(),
                'stuckCount' => $serverStatus->isOnline()
                    ? (clone $waitingDeliveries)->where('created_at', '<', now()->subMinutes(OrderDelivery::STUCK_AFTER_MINUTES))->count()
                    : 0,
                'lastPullAt' => WebBridgeDeliveryController::lastPullAt(),
            ],
        ]);
    }
}
