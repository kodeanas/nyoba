<?php

namespace App\Http\Controllers;

use App\Http\Middleware\VerifyWebBridgeSignature;
use App\Models\OrderDelivery;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pengiriman pesanan otomatis: plugin menarik antrean (pull) tiap ±20 detik lalu melapor hasil eksekusi (ack).
 * Website tidak pernah menghubungi server MC — server mati berarti pesanan menunggu di sini.
 * Plugin hanya menerima dan melapor pesanan server-nya sendiri (server dikenali dari secret-nya).
 */
class WebBridgeDeliveryController extends Controller
{
    /** Key cache waktu tarikan terakhir plugin per server (untuk admin), diikuti id server. */
    public const LAST_PULL_CACHE_KEY = 'webbridge:last-delivery-pull:';

    public function pull(Request $request): JsonResponse
    {
        $payload = $this->payload($request);

        if (($rejection = $this->rejectInvalidEnvelope('deliveries.pull', $payload)) !== null) {
            return $rejection;
        }

        $onlinePlayerNames = array_values(array_filter(
            is_array($payload['online'] ?? null) ? $payload['online'] : [],
            fn (mixed $name): bool => is_string($name) && $name !== '' && mb_strlen($name) <= 64,
        ));

        $server = $this->server($request);
        Cache::forever(self::LAST_PULL_CACHE_KEY.$server->id, now()->getTimestamp());

        $deliveries = OrderDelivery::pullForPlugin($server, array_slice($onlinePlayerNames, 0, 2000))->load('order');

        return response()->json([
            'ok' => true,
            'deliveries' => $deliveries->map(fn (OrderDelivery $delivery): array => $delivery->toPluginPayload())->all(),
        ]);
    }

    public function ack(Request $request): JsonResponse
    {
        $payload = $this->payload($request);

        if (($rejection = $this->rejectInvalidEnvelope('deliveries.ack', $payload)) !== null) {
            return $rejection;
        }

        $validator = Validator::make($payload, [
            'results' => ['required', 'array', 'max:100'],
            'results.*' => ['array'],
            'results.*.id' => ['required', 'string', 'max:40'],
            'results.*.success' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return $this->reject('deliveries.ack', $validator->errors()->first());
        }

        $accepted = 0;
        $server = $this->server($request);

        foreach ($payload['results'] as $result) {
            $delivery = OrderDelivery::query()->forServer($server)->where('public_id', $result['id'])->first();

            if ($delivery === null) {
                Log::warning('Laporan pengiriman untuk id yang tidak dikenal', ['server' => $server->slug, 'id' => $result['id']]);

                continue;
            }

            $output = is_scalar($result['output'] ?? null) ? (string) $result['output'] : null;
            $delivery->applyResult((bool) $result['success'], $output);
            $accepted++;
        }

        return response()->json(['ok' => true, 'accepted' => $accepted]);
    }

    /**
     * Waktu plugin server ini terakhir menarik antrean, atau null bila belum pernah.
     */
    public static function lastPullAt(Server $server): ?Carbon
    {
        $timestamp = Cache::get(self::LAST_PULL_CACHE_KEY.$server->id);

        return is_int($timestamp) ? Carbon::createFromTimestamp($timestamp) : null;
    }

    private function server(Request $request): Server
    {
        return $request->attributes->get(VerifyWebBridgeSignature::SERVER_ATTRIBUTE);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        return $request->attributes->get(VerifyWebBridgeSignature::PAYLOAD_ATTRIBUTE, []);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function rejectInvalidEnvelope(string $type, array $payload): ?JsonResponse
    {
        if (($payload['version'] ?? null) !== WebBridgeController::SUPPORTED_VERSION) {
            return $this->reject($type, 'unsupported version');
        }

        if (($payload['type'] ?? null) !== $type || ! is_numeric($payload['timestamp'] ?? null)) {
            return $this->reject($type, 'invalid type or timestamp');
        }

        return null;
    }

    private function reject(string $type, string $message): JsonResponse
    {
        Log::warning('Kiriman webbridge ditolak', ['type' => $type, 'reason' => $message]);

        return response()->json(['ok' => false, 'message' => $message], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
