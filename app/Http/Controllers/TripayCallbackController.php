<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentGatewayException;
use App\Models\Order;
use App\PaymentGateway;
use App\Services\Tripay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * URL Callback Tripay. Isi callback tidak dipercaya begitu saja: signature (HMAC isi mentah) dicek,
 * lalu status diambil ulang dari API detail transaksi sebelum pesanan diproses.
 * Tripay menganggap callback berhasil hanya bila dijawab {"success": true}.
 */
class TripayCallbackController extends Controller
{
    public function __invoke(Request $request, Tripay $tripay): JsonResponse
    {
        $rawBody = $request->getContent();

        if (! $tripay->hasValidCallbackSignature($rawBody, $request->header('X-Callback-Signature'))) {
            Log::warning('Tripay: callback dengan signature tidak valid ditolak.', ['ip' => $request->ip()]);

            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        if ($request->header('X-Callback-Event') !== Tripay::CALLBACK_EVENT) {
            return response()->json(['success' => false, 'message' => 'Unrecognized callback event'], 400);
        }

        $merchantRef = json_decode($rawBody, true)['merchant_ref'] ?? null;

        $order = is_string($merchantRef)
            ? Order::query()->where('code', $merchantRef)->where('gateway', PaymentGateway::Tripay)->first()
            : null;

        /** Transaksi tak dikenal (mis. tombol "Test Callback" di dashboard): jawab sukses supaya tidak diulang. */
        if ($order === null) {
            return response()->json(['success' => true]);
        }

        try {
            $order->syncWithGateway();
        } catch (PaymentGatewayException $exception) {
            Log::error($exception->getMessage(), ['order' => $order->code]);

            /** Jawaban gagal → Tripay mengirim ulang callback nanti. */
            return response()->json(['success' => false, 'message' => 'Status check failed'], 503);
        }

        return response()->json(['success' => true]);
    }
}
