<?php

namespace App\Http\Controllers;

use App\Exceptions\MidtransException;
use App\Models\CoinPackage;
use App\Models\CoinTopUp;
use App\Services\MidtransSnap;
use App\TopUpStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Top up Coin pemain: pilih paket → bayar QRIS di popup Midtrans → Coin masuk setelah Midtrans mengonfirmasi.
 */
class TopUpController extends Controller
{
    /** Maksimal checkout baru per pemain per jam (mencegah spam transaksi Midtrans). */
    private const CHECKOUTS_PER_HOUR = 10;

    /** Jeda minimal cek status ke Midtrans saat pemain membuka/refresh halaman top up. */
    private const STATUS_CHECK_COOLDOWN_SECONDS = 5;

    private const HISTORY_LIMIT = 10;

    public function index(Request $request, MidtransSnap $midtrans): View|RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.store'));
        }

        return view('topups.index', [
            'player' => $player,
            'packages' => CoinPackage::query()->active()->ordered()->get(),
            'topUps' => $player->coinTopUps()->latestFirst()->limit(self::HISTORY_LIMIT)->get(),
            'coinTransactions' => $player->coinTransactions()->latestFirst()->limit(self::HISTORY_LIMIT)->get(),
            'paymentAvailable' => $midtrans->isConfigured(),
        ]);
    }

    public function store(Request $request, MidtransSnap $midtrans): RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.topups.index'));
        }

        $validated = $request->validate([
            'coin_package_id' => ['required', 'integer', Rule::exists(CoinPackage::class, 'id')->where('is_active', true)],
        ], ['coin_package_id.*' => 'Pilih paket Coin yang tersedia.']);

        $package = CoinPackage::query()->findOrFail($validated['coin_package_id']);

        $unfinished = $player->coinTopUps()
            ->where('coin_package_id', $package->id)
            ->where('status', TopUpStatus::Pending)
            ->whereNotNull('snap_token')
            ->where('expires_at', '>', now()->addMinutes(5))
            ->latestFirst()
            ->first();

        if ($unfinished !== null && $midtrans->issuedRedirectUrl($unfinished->snap_redirect_url)) {
            return redirect()->route('evertalemc.topups.show', $unfinished)
                ->with('status', 'Kamu masih punya pembayaran paket ini yang belum selesai. Lanjutkan di sini.');
        }

        if (! $midtrans->isConfigured()) {
            return back()->with('error', 'Top up sedang tidak tersedia. Coba lagi nanti atau hubungi admin.');
        }

        $rateKey = 'topup-checkout:'.$player->id;

        if (RateLimiter::tooManyAttempts($rateKey, self::CHECKOUTS_PER_HOUR)) {
            $minutes = (int) ceil(RateLimiter::availableIn($rateKey) / 60);

            return back()->with('error', "Terlalu banyak percobaan top up. Coba lagi dalam {$minutes} menit.");
        }

        RateLimiter::hit($rateKey, 3600);

        $topUp = CoinTopUp::checkout($player, $package);

        try {
            $snap = $midtrans->createTransaction($topUp, route('evertalemc.topups.show', $topUp));
        } catch (MidtransException $exception) {
            Log::error($exception->getMessage(), ['top_up' => $topUp->code]);
            $topUp->update(['status' => TopUpStatus::Failed, 'note' => 'Gagal membuat transaksi Midtrans.']);

            return back()->with('error', 'Pembayaran gagal dibuat. Coba beberapa saat lagi.');
        }

        $topUp->update(['snap_token' => $snap['token'], 'snap_redirect_url' => $snap['redirect_url']]);

        return redirect()->route('evertalemc.topups.show', $topUp)->with('open_payment', true);
    }

    /**
     * Detail top up. Selama masih menunggu, status dicek langsung ke Midtrans setiap kali halaman dibuka
     * (dibatasi jedanya) supaya pemain tidak perlu menunggu notifikasi.
     */
    public function show(Request $request, CoinTopUp $coinTopUp, MidtransSnap $midtrans): View|RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.store'));
        }

        abort_unless($coinTopUp->player_id === $player->id, 404);

        $coinTopUp->setRelation('player', $player);

        if ($coinTopUp->isPending() && $midtrans->isConfigured()
            && Cache::add('topup-status-check:'.$coinTopUp->id, true, self::STATUS_CHECK_COOLDOWN_SECONDS)) {
            try {
                $coinTopUp->syncWithGateway($midtrans);
                $player->refresh();
            } catch (MidtransException $exception) {
                Log::warning($exception->getMessage(), ['top_up' => $coinTopUp->code]);
            }
        }

        return view('topups.show', [
            'player' => $player,
            'topUp' => $coinTopUp,
            'canBePaid' => $coinTopUp->canBePaid() && $midtrans->issuedRedirectUrl($coinTopUp->snap_redirect_url),
            'snapJsUrl' => $midtrans->snapJsUrl(),
            'clientKey' => $midtrans->clientKey(),
        ]);
    }
}
