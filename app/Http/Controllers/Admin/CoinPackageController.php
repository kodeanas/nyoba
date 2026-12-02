<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CoinPackageRequest;
use App\Models\CoinPackage;
use App\TopUpStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Paket top up Coin (jumlah Coin + harga Rupiah). Global untuk semua server karena dompet Coin dipakai bersama.
 */
class CoinPackageController extends Controller
{
    public function index(): View
    {
        return view('admin.coin-packages.index', [
            'packages' => CoinPackage::query()->ordered()->withCount(['topUps as paid_top_ups_count' => fn ($query) => $query->where('status', TopUpStatus::Paid)])->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.coin-packages.create', [
            'package' => new CoinPackage([
                'sort_order' => (int) CoinPackage::query()->max('sort_order') + 1,
                'is_active' => true,
            ]),
        ]);
    }

    public function store(CoinPackageRequest $request): RedirectResponse
    {
        $package = CoinPackage::query()->create($request->validated());

        return redirect()->route('admin.coin-packages.index')
            ->with('status', "Paket {$package->name} berhasil ditambahkan.");
    }

    public function edit(CoinPackage $coinPackage): View
    {
        return view('admin.coin-packages.edit', ['package' => $coinPackage]);
    }

    /**
     * Perubahan harga tidak memengaruhi top up yang sudah dibuat (harga disalin saat checkout).
     */
    public function update(CoinPackageRequest $request, CoinPackage $coinPackage): RedirectResponse
    {
        $coinPackage->update($request->validated());

        return redirect()->route('admin.coin-packages.index')
            ->with('status', "Paket {$coinPackage->name} berhasil diperbarui.");
    }

    public function destroy(CoinPackage $coinPackage): RedirectResponse
    {
        $coinPackage->delete();

        return redirect()->route('admin.coin-packages.index')
            ->with('status', "Paket {$coinPackage->name} berhasil dihapus. Riwayat top up-nya tetap tersimpan.");
    }
}
