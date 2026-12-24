<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAccessRequest;
use App\Models\MinecraftPlayer;
use App\Models\Player;
use App\Models\Server;
use App\Services\MinecraftPlayerDirectory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class StoreAccessController extends Controller
{
    /**
     * Key session tempat data pemain store disimpan.
     */
    public const SESSION_KEY = 'store_player';

    /**
     * Simpan nickname + edisi pemain lalu buka store (atau halaman yang tadi mau dibuka).
     * Nickname harus pernah join server ini (data dari plugin server itu); akun pemain (satu untuk semua server) dihubungkan ke UUID-nya.
     * Sebelum sinkron pemain pertama server ini diterima, semua nickname yang formatnya valid diterima.
     */
    public function store(StoreAccessRequest $request, MinecraftPlayerDirectory $directory): RedirectResponse
    {
        $edition = $request->validated('edition');
        $minecraftPlayer = $directory->resolve(Server::currentOrFail(), $request->validated('nickname'), $edition);

        $request->session()->regenerate();

        $player = $minecraftPlayer
            ? self::walletFor($minecraftPlayer)
            : self::findOrCreateByName(MinecraftPlayerDirectory::normalizeNickname($request->validated('nickname'), $edition), $edition);

        self::remember($request, $player);

        return redirect()->intended(route('server.store'));
    }

    /**
     * Ganti akun: hapus data pemain dari session dan kembali ke form nickname.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('server.store');
    }

    /**
     * Pemain yang sedang masuk store (dari session), atau null bila belum memasukkan nickname.
     */
    public static function currentPlayer(Request $request): ?Player
    {
        $session = $request->session()->get(self::SESSION_KEY);

        if (! is_array($session) || blank($session['name'] ?? null)) {
            return null;
        }

        if (filled($session['uuid'] ?? null)) {
            $player = Player::query()->where('minecraft_uuid', $session['uuid'])->first();

            if ($player !== null) {
                return $player;
            }
        }

        return self::findOrCreateByName($session['name'], $session['edition'] ?? 'java');
    }

    /**
     * Dicek lagi saat membeli: bila pemblokiran server ini aktif, dompet harus terhubung ke pemain yang masih tercatat di server ini.
     * Session lama (sebelum pemblokiran aktif) diminta memasukkan nickname ulang.
     */
    public static function canPurchase(Server $server, Player $player, MinecraftPlayerDirectory $directory): bool
    {
        if (! $directory->isEnforcing($server)) {
            return true;
        }

        return $player->minecraft_uuid !== null
            && MinecraftPlayer::query()->onServer($server)->where('uuid', $player->minecraft_uuid)->whereNotNull('name_lower')->exists();
    }

    /**
     * Dompet milik pemain server: cari lewat UUID, lalu dompet bernama sama (beda huruf besar/kecil), atau buat baru.
     * Nama & edisi dompet diselaraskan dengan data server.
     *
     * Dompet bernama sama yang terhubung ke UUID lain ikut dipindah ke UUID ini: nickname adalah identitas dompet
     * (nama yang sama muncul dengan UUID baru, mis. pindah login premium ↔ crack), dan nama dompet harus unik.
     */
    public static function walletFor(MinecraftPlayer $minecraftPlayer): Player
    {
        $edition = $minecraftPlayer->is_bedrock ? 'bedrock' : 'java';

        $player = Player::query()->where('minecraft_uuid', $minecraftPlayer->uuid)->first()
            ?? Player::query()->whereRaw('lower(name) = ?', [mb_strtolower($minecraftPlayer->name)])->first();

        if ($player?->minecraft_uuid !== null && $player->minecraft_uuid !== $minecraftPlayer->uuid) {
            Log::info('Akun pemain dipindah ke UUID baru dengan nickname yang sama.', [
                'player' => $player->id,
                'name' => $minecraftPlayer->name,
                'from' => $player->minecraft_uuid,
                'to' => $minecraftPlayer->uuid,
            ]);
        }

        if ($player === null) {
            return Player::query()->create([
                'name' => $minecraftPlayer->name,
                'minecraft_uuid' => $minecraftPlayer->uuid,
                'edition' => $edition,
            ]);
        }

        $isNameTakenByAnotherWallet = $player->name !== $minecraftPlayer->name && Player::query()
            ->whereKeyNot($player->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower($minecraftPlayer->name)])
            ->exists();

        $player->fill([
            'minecraft_uuid' => $minecraftPlayer->uuid,
            'edition' => $edition,
            ...($isNameTakenByAnotherWallet ? [] : ['name' => $minecraftPlayer->name]),
        ])->save();

        return $player;
    }

    private static function remember(Request $request, Player $player): void
    {
        $request->session()->put(self::SESSION_KEY, [
            'name' => $player->name,
            'edition' => $player->edition,
            'uuid' => $player->minecraft_uuid,
        ]);
    }

    private static function findOrCreateByName(string $name, string $edition): Player
    {
        $player = Player::query()->firstOrCreate(
            ['name' => $name],
            ['edition' => $edition],
        );

        if ($player->edition !== $edition) {
            $player->update(['edition' => $edition]);
        }

        return $player;
    }
}
