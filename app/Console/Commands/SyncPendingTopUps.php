<?php

namespace App\Console\Commands;

use App\Exceptions\MidtransException;
use App\Models\CoinTopUp;
use App\Services\MidtransSnap;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Jaring pengaman bila notifikasi Midtrans tidak sampai: top up yang masih "menunggu" padahal batas waktunya lewat
 * dicek ulang ke Status API (lunas → Coin masuk, tidak ada transaksi → kedaluwarsa).
 */
#[Signature('topup:sinkron')]
#[Description('Cek ulang ke Midtrans semua top up Coin yang masih menunggu setelah batas waktunya lewat')]
class SyncPendingTopUps extends Command
{
    public function handle(MidtransSnap $midtrans): int
    {
        if (! $midtrans->isConfigured()) {
            $this->components->warn('Kunci Midtrans belum diisi di .env — dilewati.');

            return self::SUCCESS;
        }

        $checked = 0;
        $failed = 0;

        CoinTopUp::query()->awaitingExpiryCheck()->with('player')->lazyById()->each(function (CoinTopUp $topUp) use ($midtrans, &$checked, &$failed): void {
            try {
                $topUp->syncWithGateway($midtrans);
                $checked++;
            } catch (MidtransException $exception) {
                $failed++;
                $this->components->error("{$topUp->code}: {$exception->getMessage()}");
            }
        });

        $this->components->info("{$checked} top up dicek ulang, {$failed} gagal.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
