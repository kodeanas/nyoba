<?php

namespace Tests\Concerns;

use Illuminate\Testing\TestResponse;

/**
 * Kirim request ke /api/webbridge/* dengan tanda tangan HMAC seperti plugin.
 */
trait SendsWebBridgeRequests
{
    protected string $webBridgeSecret = 'rahasia-plugin';

    protected string $webBridgeStoreSecret = 'rahasia-plugin-store';

    protected function configureWebBridgeSecret(): void
    {
        config([
            'services.webbridge.secret' => $this->webBridgeSecret,
            'services.webbridge.store_secret' => $this->webBridgeStoreSecret,
        ]);
    }

    /**
     * Endpoint /deliveries/* ditandatangani dengan secret plugin pengiriman, sisanya dengan secret statistik.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function sendToWebBridge(string $path, array $payload, ?string $secret = null): TestResponse
    {
        $body = json_encode($payload);
        $timestamp = time();
        $secret ??= str_starts_with($path, 'deliveries/') ? $this->webBridgeStoreSecret : $this->webBridgeSecret;

        return $this->call('POST', '/api/webbridge/'.$path, [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_TIMESTAMP' => (string) $timestamp,
            'HTTP_X_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$body, $secret),
        ], $body);
    }
}
