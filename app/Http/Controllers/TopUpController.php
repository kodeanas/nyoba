<?php

namespace App\Http\Controllers;

use App\CustomCoinTopUp;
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
 * Top up Coin pemain: pilih paket atau ketik jumlah custom → bayar QRIS di popup Midtrans → Coin masuk setelah Midtrans mengonfirmasi.
 */
class TopUpController extends Controller
{
    /** Maksimal checkout baru per pemain per jam (mencegah spam transaksi Midtrans). */
    private const CHECKOUTS_PER_HOUR = 10;

    /** Jeda minimal cek status ke Midtrans saat pemain membuka/refresh halaman top up. */
    private const STATUS_CHECK_COOLDOWN_SECONDS = 5;

    private const HISTORY_LIMIT = 10;

    /** Nilai pilihan "Jumlah lain" di form top up (selain id paket). */
    public const CUSTOM_CHOICE = 'custom';

    public function index(Request $request, MidtransSnap $midtrans): View|RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.store'));
        }

        return view('topups.index', [
            'player' => $player,
            'packages' => CoinPackage::query()->active()->ordered()->get(),
            'customTopUp' => CustomCoinTopUp::current(),
            'topUps' => $player->coinTopUps()->latestFirst()->limit(self::HISTORY_LIMIT)->get(),
            'coinTransactions' => $player->coinTransactions()
                ->when($request->filled('cari_mutasi'), fn ($query) => $query->whereLike('description', '%'.$request->string('cari_mutasi')->trim().'%'))
                ->latestFirst()
                ->paginate(self::HISTORY_LIMIT, pageName: 'halaman_mutasi')
                ->withQueryString()
                ->fragment('mutasi-coin'),
            'transactionSearch' => (string) $request->string('cari_mutasi')->trim(),
            'paymentAvailable' => $midtrans->isConfigured(),
        ]);
    }

    public function store(Request $request, MidtransSnap $midtrans): RedirectResponse
    {
        $player = StoreAccessController::currentPlayer($request);

        if ($player === null) {
            return redirect()->guest(route('evertalemc.topups.index'));
        }

        $customTopUp = CustomCoinTopUp::current();
        $isCustom = $request->input('coin_package_id') === self::CUSTOM_CHOICE && $customTopUp->isAvailable();

        $validated = $request->validate($isCustom ? [
            'custom_coins' => ['required', 'integer', 'min:'.$customTopUp->minCoins(), 'max:'.$customTopUp->maxCoins()],
        ] : [
            'coin_package_id' => ['required', 'integer', Rule::exists(CoinPackage::class, 'id')->where('is_active', true)],
        ], [
            'coin_package_id.*' => 'Pilih paket Coin yang tersedia.',
            'custom_coins.required' => 'Isi jumlah Coin yang mau dibeli.',
            'custom_coins.integer' => 'Jumlah Coin harus angka bulat.',
            'custom_coins.min' => 'Minimal '.number_format($customTopUp->minCoins(), 0, ',', '.').' Coin.',
            'custom_coins.max' => 'Maksimal '.number_format($customTopUp->maxCoins(), 0, ',', '.').' Coin.',
        ]);

        $package = $isCustom ? null : CoinPackage::query()->findOrFail($validated['coin_package_id']);
        $coinAmount = $isCustom ? (int) $validated['custom_coins'] : $package->coin_amount;

        $unfinished = $player->coinTopUps()
            ->where('coin_package_id', $package?->id)
            ->when($isCustom, fn ($query) => $query->where('coin_amount', $coinAmount))
            ->where('status', TopUpStatus::Pending)
            ->whereNotNull('snap_token')
            ->where('expires_at', '>', now()->addMinutes(5))
            ->latestFirst()
            ->first();

        if ($unfinished !== null && $midtrans->issuedRedirectUrl($unfinished->snap_redirect_url)) {
            return redirect()->route('evertalemc.topups.show', $unfinished)
                ->with('status', 'Kamu masih punya pembayaran dengan jumlah ini yang belum selesai. Lanjutkan di sini.');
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

        $topUp = $isCustom ? CoinTopUp::checkoutCustom($player, $coinAmount) : CoinTopUp::checkout($player, $package);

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
