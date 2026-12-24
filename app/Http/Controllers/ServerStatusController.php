<?php

namespace App\Http\Controllers;

use App\Models\Server;
use App\Services\ServerStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * API publik read-only status satu server (data dari plugin, sudah disaring:
 * tanpa saldo per pemain online, xuid, maupun TPS). Server dipilih lewat ?server=slug (bawaan server utama).
 */
class ServerStatusController extends Controller
{
    private const API_CACHE_SECONDS = 15;

    public function status(Request $request): JsonResponse
    {
        $serverStatus = $this->statusOf($request);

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

    public function economy(Request $request): JsonResponse
    {
        $economy = $this->statusOf($request)->economy();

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
     * Server yang Coming Soon / disembunyikan tidak dibuka datanya.
     */
    private function statusOf(Request $request): ServerStatus
    {
        $server = Server::query()->where('slug', (string) $request->query('server', Server::PRIMARY_SLUG))->first();

        abort_unless($server?->isPublic() ?? false, 404);

        return ServerStatus::forServer($server);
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
