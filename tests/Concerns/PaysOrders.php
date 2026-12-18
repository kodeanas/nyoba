<?php

namespace Tests\Concerns;

use App\Models\Order;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

/**
 * Pembayaran pesanan di test: kunci Midtrans Sandbox palsu, popup Snap palsu, dan pelunasan seolah Status API Midtrans
 * melaporkan "settlement".
 */
trait PaysOrders
{
    protected const SNAP_URL = 'https://app.sandbox.midtrans.com/snap/v1/transactions';

    protected function enableMidtransSandbox(bool $fakeSnapToken = true): void
    {
        config([
            'services.midtrans.server_key' => 'SB-Mid-server-TEST',
            'services.midtrans.client_key' => 'SB-Mid-client-TEST',
            'services.midtrans.signature_key' => null,
            'services.midtrans.is_production' => false,
        ]);

        if (! $fakeSnapToken) {
            return;
        }

        Http::fake([self::SNAP_URL => Http::response([
            'token' => 'snap-token-test',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-test',
        ], 201)]);
    }

    /**
     * Ganti semua respons palsu sebelumnya dengan satu respons Snap (mis. error dari Midtrans).
     */
    protected function replaceSnapResponse(PromiseInterface $response): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::SNAP_URL => $response]);
    }

    /**
     * Lunasi pesanan (bawaan: pesanan terbaru) lewat jalur status Midtrans yang asli.
     */
    protected function payOrder(?Order $order = null): Order
    {
        $order ??= Order::query()->latest('id')->firstOrFail();

        $order->applyMidtransStatus([
            'order_id' => $order->code,
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => $order->price.'.00',
            'transaction_id' => 'trx-'.$order->code,
            'payment_type' => 'qris',
        ]);

        return $order->refresh();
    }
}
