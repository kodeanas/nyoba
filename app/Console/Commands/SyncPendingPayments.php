<?php

namespace App\Console\Commands;

use App\Exceptions\PaymentGatewayException;
use App\Models\Order;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Jaring pengaman bila notifikasi Midtrans / callback Tripay tidak sampai: pesanan yang masih "menunggu pembayaran"
 * padahal batas waktunya lewat dicek ulang ke penyedianya (lunas → diproses, tidak ada transaksi → dibatalkan).
 */
#[Signature('pembayaran:sinkron')]
#[Description('Cek ulang ke penyedia pembayaran semua pesanan yang belum dibayar setelah batas waktunya lewat')]
class SyncPendingPayments extends Command
{
    public function handle(): int
    {
        $checked = 0;
        $skipped = 0;
        $failed = 0;

        Order::query()->awaitingExpiryCheck()->with('player')->lazyById()->each(function (Order $order) use (&$checked, &$skipped, &$failed): void {
            if ($order->gateway !== null && ! $order->gateway->isConfigured()) {
                $skipped++;

                return;
            }

            try {
                $order->syncWithGateway();
                $checked++;
            } catch (PaymentGatewayException $exception) {
                $failed++;
                $this->components->error("{$order->code}: {$exception->getMessage()}");
            }
        });

        if ($skipped > 0) {
            $this->components->warn("{$skipped} pesanan dilewati karena kunci penyedianya belum diisi di .env.");
        }

        $this->components->info("{$checked} pesanan dicek ulang, {$failed} gagal.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
