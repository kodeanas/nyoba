<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentGatewayException;
use App\Models\Order;
use App\PaymentGateway;
use App\Services\MidtransSnap;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * Webhook "Payment Notification URL" Midtrans. Isi notifikasi tidak dipercaya begitu saja:
 * signature dicek, lalu status diambil ulang dari Status API sebelum pesanan diproses.
 */
class MidtransNotificationController extends Controller
{
    public function __invoke(Request $request, MidtransSnap $midtrans): Response
    {
        $payload = $request->json()->all();

        if (! $midtrans->hasValidSignature($payload)) {
            Log::warning('Midtrans: notifikasi dengan signature tidak valid ditolak.', ['order_id' => $payload['order_id'] ?? null, 'ip' => $request->ip()]);

            return response('Invalid signature', 403);
        }

        $order = Order::query()->where('code', $payload['order_id'])->where('gateway', PaymentGateway::Midtrans)->first();

        /** Order tak dikenal (mis. tombol "Test notification" di dashboard): jawab 200 supaya Midtrans tidak mengulang. */
        if ($order === null) {
            return response('Ignored');
        }

        try {
            $order->syncWithGateway();
        } catch (PaymentGatewayException $exception) {
            Log::error($exception->getMessage(), ['order' => $order->code]);

            /** 503 → Midtrans mengirim ulang notifikasi nanti. */
            return response('Status check failed', 503);
        }

        return response('OK');
    }
}
