<?php

namespace App\Http\Controllers;

use App\Http\Middleware\VerifyWebBridgeSignature;
use App\Models\MinecraftPlayer;
use App\Models\WebBridgeSnapshot;
use App\Services\MinecraftPlayerDirectory;
use App\Services\RankUpgrade;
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

    public const MAX_PLAYERS_PER_BATCH = 1000;

    /**
     * Status server. Pemain yang sedang online sekaligus dicatat sebagai "pernah join" (tanpa request tambahan per login).
     */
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
     * Sinkron penuh pemain yang pernah join, dikirim per batch (maks 1000). Batch terakhir menandai sinkron selesai;
     * sejak sinkron pertama selesai, nickname store wajib ada di data ini.
     * Mode "update" = laporan satuan saat rank pemain berubah. Sinkron penuh dengan groupsIncluded mengaktifkan upgrade rank.
     */
    public function players(Request $request, MinecraftPlayerDirectory $directory, RankUpgrade $rankUpgrade): JsonResponse
    {
        $type = 'players';
        $payload = $this->payload($request);

        if (($rejection = $this->rejectInvalidEnvelope($type, $payload)) !== null) {
            return $rejection;
        }

        $validator = Validator::make($payload, [
            'mode' => ['required', 'in:full,update'],
            'batch' => ['required_if:mode,full', 'array'],
            'batch.index' => ['required_if:mode,full', 'integer', 'min:1'],
            'batch.total' => ['required_if:mode,full', 'integer', 'min:1', 'gte:batch.index'],
            'groupsIncluded' => ['sometimes', 'boolean'],
            'players' => ['present', 'array', 'max:'.self::MAX_PLAYERS_PER_BATCH],
        ]);

        if ($validator->fails()) {
            return $this->reject($type, $validator->errors()->first());
        }

        // Mode update (rank pemain berubah) membawa firstJoin/lastSeen lengkap seperti sinkron penuh, tapi tidak menandai sinkron selesai.
        $isFullSync = $payload['mode'] === 'full';
        $received = MinecraftPlayer::upsertFromPlugin($payload['players'], isFullSync: true);
        $isSyncComplete = $isFullSync && (int) $payload['batch']['index'] === (int) $payload['batch']['total'];

        if ($isSyncComplete) {
            $directory->markFullSyncComplete();

            if (($payload['groupsIncluded'] ?? false) === true) {
                $rankUpgrade->markSynced();
            }
        }

        return response()->json(['ok' => true, 'received' => $received, 'syncComplete' => $isSyncComplete]);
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
        $payload = $this->payload($request);

        if (($rejection = $this->rejectInvalidEnvelope($type, $payload)) !== null) {
            return $rejection;
        }

        $validator = Validator::make($payload, $rules);

        if ($validator->fails()) {
            return $this->reject($type, $validator->errors()->first());
        }

        $isStored = WebBridgeSnapshot::record($type, $payload, (int) $payload['timestamp']);

        if ($isStored && $type === WebBridgeSnapshot::TYPE_STATUS) {
            MinecraftPlayer::upsertFromPlugin($payload['players'], isFullSync: false);
        }

        return response()->json(['ok' => true, 'stored' => $isStored]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        return $request->attributes->get(VerifyWebBridgeSignature::PAYLOAD_ATTRIBUTE, []);
    }

    /**
     * Versi, tipe, dan timestamp wajib benar untuk semua kiriman.
     *
     * @param  array<string, mixed>  $payload
     */
    private function rejectInvalidEnvelope(string $type, array $payload): ?JsonResponse
    {
        if (($payload['version'] ?? null) !== self::SUPPORTED_VERSION) {
            return $this->reject($type, 'unsupported version');
        }

        if (($payload['type'] ?? null) !== $type || ! is_numeric($payload['timestamp'] ?? null)) {
            return $this->reject($type, 'invalid type or timestamp');
        }

        return null;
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
