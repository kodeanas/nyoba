<?php

namespace App\Http\Controllers;

use App\Http\Middleware\VerifyWebBridgeSignature;
use App\Models\WebBridgeSnapshot;
use App\Services\ServerStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        return $this->record($request, WebBridgeSnapshot::TYPE_STATUS, [
            'online' => ['required', 'integer', 'min:0'],
            'maxPlayers' => ['nullable', 'integer', 'min:0'],
            'performance' => ['nullable', 'array'],
            'performance.tps' => ['nullable', 'numeric'],
            'performance.mspt' => ['nullable', 'numeric'],
            'performance.uptimeSeconds' => ['nullable', 'integer', 'min:0'],
            'voteparty' => ['nullable', 'array'],
            'voteparty.current' => ['nullable', 'integer', 'min:0'],
            'voteparty.required' => ['nullable', 'integer', 'min:0'],
            'players' => ['present', 'array', 'max:2000'],
            'players.*.name' => ['required', 'string', 'max:64'],
            'players.*.uuid' => ['nullable', 'string', 'max:64'],
            'players.*.rank' => ['nullable', 'array'],
            'players.*.rank.group' => ['nullable', 'string', 'max:64'],
            'players.*.rank.weight' => ['nullable', 'integer'],
            'players.*.rank.prefixRaw' => ['nullable', 'string', 'max:512'],
            'players.*.bedrock' => ['nullable', 'boolean'],
            'players.*.skin' => ['nullable', 'string', 'max:512'],
            'players.*.balance' => ['nullable', 'numeric'],
        ]);
    }

    public function economy(Request $request): JsonResponse
    {
        return $this->record($request, WebBridgeSnapshot::TYPE_ECONOMY, [
            'economy' => ['required', 'array'],
            'economy.total' => ['nullable', 'numeric'],
            'economy.top' => ['present', 'array', 'max:100'],
            'economy.top.*.name' => ['required', 'string', 'max:64'],
            'economy.top.*.uuid' => ['nullable', 'string', 'max:64'],
            'economy.top.*.balance' => ['nullable', 'numeric'],
            'economy.top.*.rankGroup' => ['nullable', 'string', 'max:64'],
            'meta' => ['nullable', 'array'],
            'meta.lastResyncAt' => ['nullable', 'integer'],
            'meta.cacheEntries' => ['nullable', 'integer'],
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
            return $this->reject('unsupported version');
        }

        if (($payload['type'] ?? null) !== $type || ! is_int($payload['timestamp'] ?? null)) {
            return $this->reject('invalid type or timestamp');
        }

        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            return $this->reject($validator->errors()->first());
        }

        $isStored = WebBridgeSnapshot::record($type, $payload, $payload['timestamp']);

        return response()->json(['ok' => true, 'stored' => $isStored]);
    }

    private function reject(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
