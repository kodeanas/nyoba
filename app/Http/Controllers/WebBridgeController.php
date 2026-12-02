<?php

namespace App\Http\Controllers;

use App\Http\Middleware\VerifyWebBridgeSignature;
use App\Models\WebBridgeSnapshot;
use App\Services\ServerStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penerima kiriman plugin EvertaleWebStatistic. Harus cepat (timeout plugin 5 detik): validasi ringan lalu simpan.
 */
class WebBridgeController extends Controller
{
    public const SUPPORTED_VERSION = 1;

    public function status(Request $request): JsonResponse
    {
        /** Hanya bentuk inti yang divalidasi; field opsional (performa, rank, skin, dst.) dibaca defensif di ServerStatus
         *  supaya satu nilai yang formatnya sedikit beda (mis. uptime 86400.0) tidak membuat seluruh status ditolak. */
        return $this->record($request, WebBridgeSnapshot::TYPE_STATUS, [
            'online' => ['required', 'numeric', 'min:0'],
            'maxPlayers' => ['nullable', 'numeric'],
            'performance' => ['nullable', 'array'],
            'voteparty' => ['nullable', 'array'],
            'players' => ['present', 'array', 'max:2000'],
            'players.*' => ['array'],
            'players.*.name' => ['required', 'string', 'max:64'],
            'players.*.rank' => ['nullable', 'array'],
        ]);
    }

    public function economy(Request $request): JsonResponse
    {
        return $this->record($request, WebBridgeSnapshot::TYPE_ECONOMY, [
            'economy' => ['required', 'array'],
            'economy.total' => ['nullable', 'numeric'],
            'economy.top' => ['present', 'array', 'max:100'],
            'economy.top.*' => ['array'],
            'economy.top.*.name' => ['required', 'string', 'max:64'],
            'meta' => ['nullable', 'array'],
        ]);
    }

    /**
     * Dipanggil plugin lewat `/webbridge status` tanpa tanda tangan, jadi hanya waktu terima yang dibuka.
     */
    public function health(ServerStatus $serverStatus): JsonResponse
    {
        return response()->json($serverStatus->health());
    }

    /**
     * @param  array<string, array<int, string>>  $rules
     */
    private function record(Request $request, string $type, array $rules): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = $request->attributes->get(VerifyWebBridgeSignature::PAYLOAD_ATTRIBUTE, []);

        if (($payload['version'] ?? null) !== self::SUPPORTED_VERSION) {
            return $this->reject($type, 'unsupported version');
        }

        if (($payload['type'] ?? null) !== $type || ! is_numeric($payload['timestamp'] ?? null)) {
            return $this->reject($type, 'invalid type or timestamp');
        }

        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            return $this->reject($type, $validator->errors()->first());
        }

        $isStored = WebBridgeSnapshot::record($type, $payload, (int) $payload['timestamp']);

        return response()->json(['ok' => true, 'stored' => $isStored]);
    }

    /**
     * Pesan muncul di `/webbridge status` plugin (160 karakter pertama) dan di log aplikasi (log Dokploy).
     */
    private function reject(string $type, string $message): JsonResponse
    {
        Log::warning('Kiriman webbridge ditolak', ['type' => $type, 'reason' => $message]);

        return response()->json(['ok' => false, 'message' => $message], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
