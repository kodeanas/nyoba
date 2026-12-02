<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Services\ServerStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

/**
 * Halaman "Status Server" EvertaleMC + API publik read-only (data dari plugin, sudah disaring:
 * tanpa saldo per pemain online, xuid, maupun TPS).
 */
class ServerStatusController extends Controller
{
    private const API_CACHE_SECONDS = 15;

    public function show(ServerStatus $serverStatus): View
    {
        return view('server-status', [
            'server' => Server::query()->where('slug', StoreController::SERVER_SLUG)->firstOrFail(),
            'serverStatus' => $serverStatus,
            'players' => $serverStatus->players(),
            'economy' => $serverStatus->economy(),
        ]);
    }

    public function status(ServerStatus $serverStatus): JsonResponse
    {
        return $this->cachedJson([
            'online' => $serverStatus->isOnline(),
            'lastSeenAt' => $serverStatus->lastStatusAt()?->toIso8601String(),
            'players' => [
                'online' => $serverStatus->onlineCount(),
                'max' => $serverStatus->maxPlayers(),
                'list' => array_map(fn (array $player): array => [
                    'name' => $player['name'],
                    'bedrock' => $player['isBedrock'],
                    'rank' => $player['rankGroup'],
                    'avatar' => $player['avatarUrl'],
                ], $serverStatus->players()),
            ],
            'voteParty' => $serverStatus->voteParty(),
        ]);
    }

    public function economy(ServerStatus $serverStatus): JsonResponse
    {
        $economy = $serverStatus->economy();

        return $this->cachedJson($economy === null ? null : [
            'total' => $economy['total'],
            'top' => array_map(fn (array $entry): array => [
                'position' => $entry['position'],
                'name' => $entry['name'],
                'balance' => $entry['balance'],
                'rank' => $entry['rankGroup'],
            ], $economy['top']),
            'updatedAt' => $economy['receivedAt']->toIso8601String(),
            'stale' => $economy['isStale'],
        ]);
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    private function cachedJson(?array $data): JsonResponse
    {
        return response()->json(['data' => $data])
            ->setPublic()
            ->setMaxAge(self::API_CACHE_SECONDS);
    }
}
