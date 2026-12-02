<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\MidtransException;
use App\Http\Controllers\Controller;
use App\Models\CoinTopUp;
use App\Services\MidtransSnap;
use App\TopUpStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Riwayat top up Coin (semua server). Status mengikuti Midtrans; admin bisa memaksa cek ulang bila notifikasi telat.
 */
class TopUpController extends Controller
{
    public function index(Request $request, MidtransSnap $midtrans): View
    {
        $status = TopUpStatus::tryFrom((string) $request->query('status')) ?? TopUpStatus::Paid;
        $search = trim((string) $request->query('cari'));

        $topUps = CoinTopUp::query()
            ->with('player')
            ->where('status', $status)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('code', '%'.strtoupper($search).'%')
                ->orWhereHas('player', fn ($query) => $query->whereLike('name', "%{$search}%"))))
            ->latestFirst()
            ->paginate(20)
            ->withQueryString();

        $paid = CoinTopUp::query()->where('status', TopUpStatus::Paid);

        return view('admin.topups.index', [
            'topUps' => $topUps,
            'selectedStatus' => $status,
            'statusCounts' => CoinTopUp::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'search' => $search,
            'revenueToday' => (int) (clone $paid)->where('paid_at', '>=', today())->sum('price'),
            'revenueThisMonth' => (int) (clone $paid)->where('paid_at', '>=', today()->startOfMonth())->sum('price'),
            'midtransConfigured' => $midtrans->isConfigured(),
            'midtransProduction' => $midtrans->isProduction(),
            'notificationUrl' => route('midtrans.notification'),
        ]);
    }

    public function show(CoinTopUp $coinTopUp): View
    {
        return view('admin.topups.show', [
            'topUp' => $coinTopUp->load(['player', 'coinTransactions']),
        ]);
    }

    /**
     * Cek ulang status ke Midtrans — untuk pemain yang sudah bayar tapi Coin belum masuk.
     */
    public function sync(CoinTopUp $coinTopUp, MidtransSnap $midtrans): RedirectResponse
    {
        $previousStatus = $coinTopUp->status;

        try {
            $coinTopUp->syncWithGateway($midtrans);
        } catch (MidtransException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $message = $coinTopUp->status === $previousStatus
            ? "Status {$coinTopUp->code} di Midtrans: ".($coinTopUp->gateway_status ?? 'belum ada transaksi').'. Tidak ada perubahan.'
            : "Status {$coinTopUp->code} diperbarui: {$coinTopUp->status->label()}.";

        return redirect()->route('admin.topups.show', $coinTopUp)->with('status', $message);
    }
}
