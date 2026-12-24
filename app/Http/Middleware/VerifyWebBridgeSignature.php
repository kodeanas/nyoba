<?php

namespace App\Http\Middleware;

use App\Models\Server;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use JsonException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Verifikasi kiriman plugin Evertale. Parameter middleware memilih secret: "statistic" (EvertaleWebStatistic, bawaan)
 * atau "store" (plugin pengiriman pesanan) — dipisah supaya bocornya secret statistik tidak bisa memalsukan laporan pengiriman.
 *
 * Tiap server punya secret sendiri (dibuat di Global Setting → Server; EvertaleMC boleh tetap memakai .env).
 * Server pengirim dikenali dari secret yang cocok, jadi plugin tidak perlu menyebut nama server.
 *
 * X-Signature = HMAC-SHA256(secret, X-Timestamp + "." + rawBody), timestamp maksimal 5 menit dari sekarang,
 * dan signature yang sama tidak boleh dipakai dua kali (anti replay). Payload hasil decode dan server pengirim disimpan di atribut request.
 */
class VerifyWebBridgeSignature
{
    public const PAYLOAD_ATTRIBUTE = 'webbridge';

    public const SERVER_ATTRIBUTE = 'webbridgeServer';

    public const MAX_CLOCK_SKEW_SECONDS = 300;

    public const MAX_DECOMPRESSED_BYTES = 2 * 1024 * 1024;

    public function handle(Request $request, Closure $next, string $plugin = 'statistic'): Response
    {
        $plugin = array_key_exists($plugin, Server::WEBBRIDGE_SECRETS) ? $plugin : 'statistic';

        /** @var array<int, array{server: Server, secret: string}> $candidates */
        $candidates = Server::query()->ordered()->get()
            ->map(fn (Server $server): array => ['server' => $server, 'secret' => $server->webbridgeSecret($plugin)])
            ->filter(fn (array $candidate): bool => $candidate['secret'] !== '')
            ->values()
            ->all();

        abort_if($candidates === [], Response::HTTP_SERVICE_UNAVAILABLE, 'webbridge secret not configured');

        $timestamp = (string) $request->header('X-Timestamp');
        $signature = strtolower((string) $request->header('X-Signature'));

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > self::MAX_CLOCK_SKEW_SECONDS) {
            abort(Response::HTTP_UNAUTHORIZED, 'invalid timestamp');
        }

        $rawBody = $request->getContent();

        $server = $signature === '' ? null : collect($candidates)
            ->first(fn (array $candidate): bool => hash_equals(hash_hmac('sha256', $timestamp.'.'.$rawBody, $candidate['secret']), $signature))['server'] ?? null;

        abort_if($server === null, Response::HTTP_UNAUTHORIZED, 'invalid signature');

        if (! Cache::add('webbridge-signature:'.$signature, true, self::MAX_CLOCK_SKEW_SECONDS * 2)) {
            abort(Response::HTTP_CONFLICT, 'duplicate request');
        }

        if ($request->header('Content-Encoding') === 'gzip') {
            $rawBody = @gzdecode($rawBody, self::MAX_DECOMPRESSED_BYTES);
            abort_if($rawBody === false, Response::HTTP_BAD_REQUEST, 'bad gzip');
        }

        try {
            $payload = json_decode($rawBody, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(Response::HTTP_BAD_REQUEST, 'invalid json');
        }

        abort_unless(is_array($payload), Response::HTTP_BAD_REQUEST, 'invalid json');

        $request->attributes->set(self::PAYLOAD_ATTRIBUTE, $payload);
        $request->attributes->set(self::SERVER_ATTRIBUTE, $server);
        Server::setCurrent($server);

        return $next($request);
    }
}
