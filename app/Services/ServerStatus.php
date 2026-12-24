<?php

namespace App\Services;

use App\Models\Server;
use App\Models\WebBridgeSnapshot;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Data satu server dari snapshot terakhir plugin EvertaleWebStatistic di server itu (bawaan: Server::current()).
 * Website tidak pernah menghubungi server Minecraft — semua dari data yang dikirim plugin.
 * Didaftarkan scoped (satu query per request) di AppServiceProvider. Untuk server lain pakai ServerStatus::forServer().
 */
class ServerStatus
{
    /** Status dianggap offline bila tidak ada kiriman selama 3× interval (60 detik). */
    public const OFFLINE_AFTER_SECONDS = 180;

    /** Data ekonomi dianggap basi setelah 3× interval (300 detik). */
    public const ECONOMY_STALE_AFTER_SECONDS = 900;

    /** Gambar prefix rank: public/images/ranks/{grup-luckperms}-prefix.png. */
    public const RANK_IMAGE_PATH = 'images/ranks/%s-prefix.png';

    public const PLAYER_HEAD_DIRECTORY = 'player-heads';

    public const DEFAULT_HEAD_PATH = 'images/default-head.png';

    private const SKIN_URL_PATTERN = '#^https?://textures\.minecraft\.net/texture/([0-9a-f]{32,128})$#i';

    /** @var array<int, Collection<string, WebBridgeSnapshot>> snapshot per id server */
    private array $snapshots = [];

    private ?Server $server = null;

    /** @var array<string, string|null> */
    private array $rankImageUrls = [];

    public static function forServer(Server $server): self
    {
        $status = new self;
        $status->server = $server;

        return $status;
    }

    public function server(): ?Server
    {
        return $this->server ?? Server::current();
    }

    public function hasStatusData(): bool
    {
        return $this->snapshot(WebBridgeSnapshot::TYPE_STATUS) !== null;
    }

    public function isOnline(): bool
    {
        $receivedAt = $this->lastStatusAt();

        return $receivedAt !== null && $receivedAt->gt(now()->subSeconds(self::OFFLINE_AFTER_SECONDS));
    }

    public function lastStatusAt(): ?Carbon
    {
        return $this->snapshot(WebBridgeSnapshot::TYPE_STATUS)?->received_at;
    }

    public function onlineCount(): int
    {
        return $this->isOnline() ? max(0, (int) $this->statusValue('online', 0)) : 0;
    }

    public function maxPlayers(): ?int
    {
        return self::intOrNull($this->statusValue('maxPlayers'));
    }

    /**
     * Pemain yang sedang online (kosong bila server offline). Saldo & xuid sengaja tidak ikut.
     *
     * @return list<array{name: string, isBedrock: bool, rankGroup: ?string, rankImageUrl: ?string, prefixHtml: HtmlString, avatarUrl: string}>
     */
    public function players(): array
    {
        if (! $this->isOnline()) {
            return [];
        }

        $players = $this->statusValue('players', []);

        return array_values(array_map(function (array $player): array {
            $rank = is_array($player['rank'] ?? null) ? $player['rank'] : [];
            $rankGroup = self::stringOrNull($rank['group'] ?? null);

            return [
                'name' => (string) $player['name'],
                'isBedrock' => filter_var($player['bedrock'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'rankGroup' => $rankGroup,
                'rankImageUrl' => $this->rankImageUrl($rankGroup),
                'prefixHtml' => MinecraftText::toHtml(self::stringOrNull($rank['prefixRaw'] ?? null)),
                'avatarUrl' => $this->avatarUrl(self::stringOrNull($player['skin'] ?? null)),
            ];
        }, array_filter(is_array($players) ? $players : [], fn (mixed $player): bool => is_array($player) && isset($player['name']))));
    }

    /**
     * Hanya untuk admin.
     *
     * @return array{tps: ?float, mspt: ?float, uptimeSeconds: ?int}|null
     */
    public function performance(): ?array
    {
        $performance = $this->statusValue('performance');

        if (! is_array($performance)) {
            return null;
        }

        return [
            'tps' => is_numeric($performance['tps'] ?? null) ? (float) $performance['tps'] : null,
            'mspt' => is_numeric($performance['mspt'] ?? null) ? (float) $performance['mspt'] : null,
            'uptimeSeconds' => self::intOrNull($performance['uptimeSeconds'] ?? null),
        ];
    }

    /**
     * Angka Vote Party terakhir (tetap ditampilkan walau server sedang restart).
     *
     * @return array{current: int, required: int}|null
     */
    public function voteParty(): ?array
    {
        $voteParty = $this->statusValue('voteparty');
        $current = self::intOrNull(is_array($voteParty) ? ($voteParty['current'] ?? null) : null);
        $required = self::intOrNull(is_array($voteParty) ? ($voteParty['required'] ?? null) : null);

        if ($current === null || $required === null || $required <= 0) {
            return null;
        }

        return ['current' => $current, 'required' => $required];
    }

    /**
     * @return array{total: ?float, top: list<array{position: int, name: string, balance: ?float, rankGroup: ?string, rankImageUrl: ?string, avatarUrl: string}>, receivedAt: Carbon, isStale: bool, lastResyncAt: ?Carbon, cacheEntries: ?int}|null
     */
    public function economy(): ?array
    {
        $snapshot = $this->snapshot(WebBridgeSnapshot::TYPE_ECONOMY);

        if ($snapshot === null) {
            return null;
        }

        $economy = $snapshot->payload['economy'] ?? [];
        $meta = is_array($snapshot->payload['meta'] ?? null) ? $snapshot->payload['meta'] : [];
        $top = array_values(array_filter($economy['top'] ?? [], 'is_array'));
        $knownSkins = $this->knownSkinsByName();

        return [
            'total' => is_numeric($economy['total'] ?? null) ? (float) $economy['total'] : null,
            'top' => array_map(fn (array $entry, int $index): array => [
                'position' => $index + 1,
                'name' => (string) $entry['name'],
                'balance' => is_numeric($entry['balance'] ?? null) ? (float) $entry['balance'] : null,
                'rankGroup' => self::stringOrNull($entry['rankGroup'] ?? null),
                'rankImageUrl' => $this->rankImageUrl(self::stringOrNull($entry['rankGroup'] ?? null)),
                'avatarUrl' => $this->avatarUrl($knownSkins[mb_strtolower((string) $entry['name'])] ?? null),
            ], $top, array_keys($top)),
            'receivedAt' => $snapshot->received_at,
            'isStale' => $snapshot->received_at->lt(now()->subSeconds(self::ECONOMY_STALE_AFTER_SECONDS)),
            'lastResyncAt' => ($lastResyncAt = self::intOrNull($meta['lastResyncAt'] ?? null)) !== null ? Carbon::createFromTimestamp($lastResyncAt) : null,
            'cacheEntries' => self::intOrNull($meta['cacheEntries'] ?? null),
        ];
    }

    /**
     * Ringkasan untuk GET /api/webbridge/health (tanpa isi data).
     *
     * @return array{status: array{lastReceivedAt: ?int, stale: bool}, economy: array{lastReceivedAt: ?int, stale: bool}}
     */
    public function health(): array
    {
        $describe = function (string $type, int $staleAfterSeconds): array {
            $receivedAt = $this->snapshot($type)?->received_at;

            return [
                'lastReceivedAt' => $receivedAt?->getTimestamp(),
                'stale' => $receivedAt === null || $receivedAt->lt(now()->subSeconds($staleAfterSeconds)),
            ];
        };

        return [
            'status' => $describe(WebBridgeSnapshot::TYPE_STATUS, self::OFFLINE_AFTER_SECONDS),
            'economy' => $describe(WebBridgeSnapshot::TYPE_ECONOMY, self::ECONOMY_STALE_AFTER_SECONDS),
        ];
    }

    public function rankImageUrl(?string $group): ?string
    {
        $slug = Str::slug((string) $group);

        if ($slug === '') {
            return null;
        }

        return $this->rankImageUrls[$slug] ??= is_file(public_path(sprintf(self::RANK_IMAGE_PATH, $slug)))
            ? asset(sprintf(self::RANK_IMAGE_PATH, $slug))
            : null;
    }

    /**
     * Kepala pemain dari URL tekstur skin (ikut SkinsRestorer, jadi pemain crack juga punya skin).
     * Yang sudah pernah dipotong langsung dilayani sebagai file statis; yang belum lewat PlayerHeadController.
     */
    public function avatarUrl(?string $skinUrl): string
    {
        $textureId = self::textureIdFromSkinUrl($skinUrl);

        if ($textureId === null) {
            return asset(self::DEFAULT_HEAD_PATH);
        }

        $path = self::PLAYER_HEAD_DIRECTORY.'/'.$textureId.'.png';

        return Storage::disk('public')->exists($path)
            ? Storage::disk('public')->url($path)
            : route('player-heads.show', $textureId);
    }

    public static function textureIdFromSkinUrl(?string $skinUrl): ?string
    {
        return preg_match(self::SKIN_URL_PATTERN, (string) $skinUrl, $matches) ? strtolower($matches[1]) : null;
    }

    /**
     * Data ekonomi tidak membawa skin; pakai skin dari daftar pemain di snapshot status terakhir bila namanya ada.
     *
     * @return array<string, string>
     */
    private function knownSkinsByName(): array
    {
        $players = $this->statusValue('players', []);

        return collect(is_array($players) ? $players : [])
            ->filter(fn (mixed $player): bool => is_array($player) && isset($player['name']) && is_string($player['skin'] ?? null))
            ->mapWithKeys(fn (array $player): array => [mb_strtolower((string) $player['name']) => $player['skin']])
            ->all();
    }

    private static function intOrNull(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private function statusValue(string $key, mixed $default = null): mixed
    {
        return $this->snapshot(WebBridgeSnapshot::TYPE_STATUS)?->payload[$key] ?? $default;
    }

    private function snapshot(string $type): ?WebBridgeSnapshot
    {
        $server = $this->server();

        if ($server === null) {
            return null;
        }

        $this->snapshots[$server->id] ??= WebBridgeSnapshot::query()->where('server_id', $server->id)->get()->keyBy('type');

        return $this->snapshots[$server->id]->get($type);
    }
}
