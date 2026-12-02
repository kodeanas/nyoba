<?php

use App\Http\Controllers\ServerStatusController;
use App\Http\Controllers\WebBridgeController;
use App\Http\Middleware\VerifyWebBridgeSignature;
use Illuminate\Support\Facades\Route;

/*
| Plugin EvertaleWebStatistic (server EvertaleMC) → website. Endpoint di config.yml plugin: https://<domain>/api/webbridge
| POST wajib bertanda tangan HMAC (WEBBRIDGE_SECRET). /health dipanggil plugin tanpa tanda tangan dan tidak membuka isi data.
*/
Route::prefix('webbridge')->name('webbridge.')->middleware('throttle:30,1')->group(function (): void {
    Route::get('/health', [WebBridgeController::class, 'health'])->name('health');

    Route::middleware(VerifyWebBridgeSignature::class)->group(function (): void {
        Route::post('/status', [WebBridgeController::class, 'status'])->name('status');
        Route::post('/economy', [WebBridgeController::class, 'economy'])->name('economy');
    });
});

/* API publik read-only untuk frontend (data sudah disaring). */
Route::prefix('server')->name('api.server.')->middleware('throttle:60,1')->group(function (): void {
    Route::get('/status', [ServerStatusController::class, 'status'])->name('status');
    Route::get('/economy', [ServerStatusController::class, 'economy'])->name('economy');
});
