<?php

namespace App\Services;

use App\Models\MinecraftPlayer;
use App\Models\Server;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Pengecekan nickname store terhadap data pemain dari plugin server itu.
 * Pemblokiran per server baru aktif setelah sinkron penuh pertama server itu diterima
 * (sebelumnya data masih kosong → semua pemain akan tertolak).
 */
class MinecraftPlayerDirectory
{
    public const BEDROCK_PREFIX = '.';

    public function isEnforcing(Server $server): bool
    {
        return $this->lastFullSyncAt($server) !== null;
    }

    public function lastFullSyncAt(Server $server): ?Carbon
    {
        return $server->players_synced_at;
    }

    public function markFullSyncComplete(Server $server): void
    {
        $server->forceFill(['players_synced_at' => now()])->save();
    }

    public function knownPlayerCount(Server $server): int
    {
        return MinecraftPlayer::query()->onServer($server)->whereNotNull('name_lower')->count();
    }

    /**
     * Nickname seperti yang tercatat di server: Bedrock (Floodgate) selalu berawalan titik.
     */
    public static function normalizeNickname(string $nickname, string $edition): string
    {
        $nickname = trim($nickname);

        if ($edition === 'bedrock' && ! str_starts_with($nickname, self::BEDROCK_PREFIX)) {
            return self::BEDROCK_PREFIX.$nickname;
        }

        return $nickname;
    }

    /**
     * Cari pemain di data server ini. Null = pemblokiran belum aktif (masa transisi), nickname dipakai apa adanya.
     *
     * @throws ValidationException nickname tidak ditemukan / terdaftar di edisi lain
     */
    public function resolve(Server $server, string $nickname, string $edition): ?MinecraftPlayer
    {
        if (! $this->isEnforcing($server)) {
            return null;
        }

        $player = MinecraftPlayer::findByName($server, self::normalizeNickname($nickname, $edition));

        if ($player === null && $edition === 'java') {
            $bedrockPlayer = MinecraftPlayer::findByName($server, self::BEDROCK_PREFIX.$nickname);

            if ($bedrockPlayer?->is_bedrock) {
                throw ValidationException::withMessages(['nickname' => 'Nickname ini terdaftar sebagai pemain Bedrock. Pilih Bedrock lalu coba lagi.']);
            }
        }

        if ($player === null) {
            throw ValidationException::withMessages(['nickname' => "Nickname belum pernah join {$server->name}. Kalau baru pertama kali join, tunggu 1 menit lalu coba lagi."]);
        }

        if ($player->is_bedrock !== ($edition === 'bedrock')) {
            throw ValidationException::withMessages(['nickname' => $player->is_bedrock
                ? 'Nickname ini terdaftar sebagai pemain Bedrock. Pilih Bedrock lalu coba lagi.'
                : 'Nickname ini terdaftar sebagai pemain Java. Pilih Java lalu coba lagi.']);
        }

        return $player;
    }
}
