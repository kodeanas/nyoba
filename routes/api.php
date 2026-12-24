<?php

use App\Http\Controllers\ServerStatusController;
use App\Http\Controllers\WebBridgeController;
use App\Http\Controllers\WebBridgeDeliveryController;
use App\Http\Middleware\VerifyWebBridgeSignature;
use Illuminate\Support\Facades\Route;

/*
| Plugin EvertaleWebStatistic & EvertaleStore (semua server; server dikenali dari secret-nya) → website. Endpoint di config.yml plugin: https://<domain>/api/webbridge
| POST wajib bertanda tangan HMAC (secret per server, lihat VerifyWebBridgeSignature). /health dipanggil plugin tanpa tanda tangan dan tidak membuka isi data.
*/
Route::prefix('webbridge')->name('webbridge.')->middleware('throttle:webbridge')->group(function (): void {
    Route::get('/health', [WebBridgeController::class, 'health'])->name('health');

    Route::middleware(VerifyWebBridgeSignature::class)->group(function (): void {
        Route::post('/status', [WebBridgeController::class, 'status'])->name('status');
        Route::post('/economy', [WebBridgeController::class, 'economy'])->name('economy');
        Route::post('/players', [WebBridgeController::class, 'players'])->name('players');
    });

    /* Plugin pengiriman pesanan (EvertaleStore): secret terpisah dari plugin statistik. */
    Route::middleware(VerifyWebBridgeSignature::class.':store')->group(function (): void {
        Route::post('/deliveries/pull', [WebBridgeDeliveryController::class, 'pull'])->name('deliveries.pull');
        Route::post('/deliveries/ack', [WebBridgeDeliveryController::class, 'ack'])->name('deliveries.ack');
    });
});

/* API publik read-only untuk frontend (data sudah disaring). */
Route::prefix('server')->name('api.server.')->middleware('throttle:public-api')->group(function (): void {
    Route::get('/status', [ServerStatusController::class, 'status'])->name('status');
    Route::get('/economy', [ServerStatusController::class, 'economy'])->name('economy');
});
