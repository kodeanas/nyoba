<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Jumlah member & member online Discord dari API invite publik Discord (gratis, tanpa bot/token).
 * Diambil paling sering sekali per CACHE_SECONDS; bila Discord gagal dihubungi dipakai angka terakhir yang berhasil.
 */
class DiscordInvite
{
    public const CACHE_SECONDS = 900;

    private const API_URL = 'https://discord.com/api/v10/invites/%s?with_counts=true';

    private const INVITE_CODE_PATTERN = '#^(?:https?://)?(?:www\.)?(?:discord\.gg|discord(?:app)?\.com/invite)/([A-Za-z0-9-]{2,32})/?$#i';

    /**
     * @return array{members: int, online: int}|null null bila link Discord kosong/bukan link invite, atau belum pernah berhasil diambil.
     */
    public function counts(): ?array
    {
        $code = self::inviteCode(Setting::get(Setting::SOCIAL_DISCORD_URL));

        if ($code === null) {
            return null;
        }

        $counts = Cache::remember("discord-invite:{$code}", self::CACHE_SECONDS, function () use ($code): array {
            $fetched = $this->fetch($code);

            if ($fetched !== null) {
                Cache::forever("discord-invite-last:{$code}", $fetched);

                return $fetched;
            }

            /** Gagal: pakai angka terakhir; [] = belum pernah berhasil (tetap di-cache supaya tidak mencoba tiap request). */
            return Cache::get("discord-invite-last:{$code}", []);
        });

        return $counts === [] ? null : $counts;
    }

    /**
     * Kode invite dari link discord.gg/KODE atau discord.com/invite/KODE. Link pemendek lain (mis. dsc.gg) tidak didukung.
     */
    public static function inviteCode(?string $url): ?string
    {
        if (blank($url) || ! preg_match(self::INVITE_CODE_PATTERN, trim($url), $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * @return array{members: int, online: int}|null
     */
    private function fetch(string $code): ?array
    {
        try {
            $response = Http::acceptJson()->timeout(3)->get(sprintf(self::API_URL, rawurlencode($code)));
        } catch (ConnectionException $exception) {
            Log::warning('Discord: gagal mengambil jumlah member.', ['error' => $exception->getMessage()]);

            return null;
        }

        $members = $response->json('approximate_member_count');
        $online = $response->json('approximate_presence_count');

        if (! $response->successful() || ! is_int($members) || ! is_int($online)) {
            Log::warning('Discord: jawaban invite tidak berisi jumlah member.', ['status' => $response->status()]);

            return null;
        }

        return ['members' => $members, 'online' => $online];
    }
}
