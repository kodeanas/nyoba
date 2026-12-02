<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAccessRequest;
use App\Models\Player;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StoreAccessController extends Controller
{
    /**
     * Key session tempat data pemain store disimpan.
     */
    public const SESSION_KEY = 'store_player';

    /**
     * Simpan nickname + edisi pemain lalu buka store (atau halaman yang tadi mau dibuka).
     * Dompet Coin dibuat otomatis untuk nickname baru.
     *
     * Sementara masih dummy: semua nickname yang valid langsung diberi akses (saldo awal 0, isi lewat top up).
     * Nanti di sini memanggil API pengecekan server Minecraft; jika return 200,
     * simpan juga key akses dan masa berlakunya dari response API.
     */
    public function store(StoreAccessRequest $request): RedirectResponse
    {
        $request->session()->regenerate();

        $player = $this->findOrCreatePlayer($request->validated('nickname'), $request->validated('edition'));

        $request->session()->put(self::SESSION_KEY, ['name' => $player->name, 'edition' => $player->edition]);

        return redirect()->intended(route('evertalemc.store'));
    }

    /**
     * Ganti akun: hapus data pemain dari session dan kembali ke form nickname.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('evertalemc.store');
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

        return (new self)->findOrCreatePlayer($session['name'], $session['edition'] ?? 'java');
    }

    private function findOrCreatePlayer(string $name, string $edition): Player
    {
        $player = Player::query()->firstOrCreate(
            ['name' => $name],
            ['edition' => $edition, 'coin_balance' => 0],
        );

        if ($player->edition !== $edition) {
            $player->update(['edition' => $edition]);
        }

        return $player;
    }
}
