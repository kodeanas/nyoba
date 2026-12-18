<?php

namespace App\Console\Commands;

use App\Exceptions\PaymentGatewayException;
use App\Models\CoinTopUp;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Jaring pengaman bila notifikasi Midtrans / callback Tripay tidak sampai: top up yang masih "menunggu" padahal
 * batas waktunya lewat dicek ulang ke penyedianya (lunas → Coin masuk, tidak ada transaksi → kedaluwarsa).
 */
#[Signature('topup:sinkron')]
#[Description('Cek ulang ke penyedia pembayaran semua top up Coin yang masih menunggu setelah batas waktunya lewat')]
class SyncPendingTopUps extends Command
{
    public function handle(): int
    {
        $checked = 0;
        $skipped = 0;
        $failed = 0;

        CoinTopUp::query()->awaitingExpiryCheck()->with('player')->lazyById()->each(function (CoinTopUp $topUp) use (&$checked, &$skipped, &$failed): void {
            if (! $topUp->gateway->isConfigured()) {
                $skipped++;

                return;
            }

            try {
                $topUp->syncWithGateway();
                $checked++;
            } catch (PaymentGatewayException $exception) {
                $failed++;
                $this->components->error("{$topUp->code}: {$exception->getMessage()}");
            }
        });

        if ($skipped > 0) {
            $this->components->warn("{$skipped} top up dilewati karena kunci penyedianya belum diisi di .env.");
        }

        $this->components->info("{$checked} top up dicek ulang, {$failed} gagal.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
