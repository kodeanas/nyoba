<?php

namespace App\Services;

use App\Models\MinecraftPlayer;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Pengecekan nickname store terhadap data pemain dari plugin.
 * Pemblokiran baru aktif setelah sinkron penuh pertama diterima (sebelumnya data masih kosong → semua pemain akan tertolak).
 */
class MinecraftPlayerDirectory
{
    /** Key setting: epoch detik sinkron penuh terakhir yang selesai. */
    public const SYNCED_AT_SETTING = 'minecraft_players_synced_at';

    public const BEDROCK_PREFIX = '.';

    public function isEnforcing(): bool
    {
        return $this->lastFullSyncAt() !== null;
    }

    public function lastFullSyncAt(): ?Carbon
    {
        $timestamp = Setting::get(self::SYNCED_AT_SETTING);

        return is_numeric($timestamp) ? Carbon::createFromTimestamp((int) $timestamp) : null;
    }

    public function markFullSyncComplete(): void
    {
        Setting::put(self::SYNCED_AT_SETTING, (string) now()->getTimestamp());
    }

    public function knownPlayerCount(): int
    {
        return MinecraftPlayer::query()->whereNotNull('name_lower')->count();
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
     * Cari pemain di data server. Null = pemblokiran belum aktif (masa transisi), nickname dipakai apa adanya.
     *
     * @throws ValidationException nickname tidak ditemukan / terdaftar di edisi lain
     */
    public function resolve(string $nickname, string $edition): ?MinecraftPlayer
    {
        if (! $this->isEnforcing()) {
            return null;
        }

        $player = MinecraftPlayer::findByName(self::normalizeNickname($nickname, $edition));

        if ($player === null && $edition === 'java') {
            $bedrockPlayer = MinecraftPlayer::findByName(self::BEDROCK_PREFIX.$nickname);

            if ($bedrockPlayer?->is_bedrock) {
                throw ValidationException::withMessages(['nickname' => 'Nickname ini terdaftar sebagai pemain Bedrock. Pilih Bedrock lalu coba lagi.']);
            }
        }

        if ($player === null) {
            throw ValidationException::withMessages(['nickname' => 'Nickname belum pernah join EvertaleMC. Kalau baru pertama kali join, tunggu 1 menit lalu coba lagi.']);
        }

        if ($player->is_bedrock !== ($edition === 'bedrock')) {
            throw ValidationException::withMessages(['nickname' => $player->is_bedrock
                ? 'Nickname ini terdaftar sebagai pemain Bedrock. Pilih Bedrock lalu coba lagi.'
                : 'Nickname ini terdaftar sebagai pemain Java. Pilih Java lalu coba lagi.']);
        }

        return $player;
    }
}
