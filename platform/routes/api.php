<?php

use App\Http\Controllers\Api\GitHubWebhookController;
use App\Http\Controllers\Api\PluginCallbackController;
use App\Http\Controllers\Api\ShopifyWebhookController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/plugin')->middleware('throttle:plugin-api')->group(function (): void {
    Route::post('/pair', [PluginCallbackController::class, 'pair'])->name('api.plugin.pair');
    Route::post('/auto-connect', [PluginCallbackController::class, 'autoConnect'])->name('api.plugin.auto-connect');
    Route::post('/confirm-login', [PluginCallbackController::class, 'confirmLogin'])->name('api.plugin.confirm-login');
    Route::post('/status', [PluginCallbackController::class, 'statusCheck'])->name('api.plugin.status');
    Route::post('/remote-disconnect', [PluginCallbackController::class, 'remoteDisconnect'])->name('api.plugin.remote-disconnect');
    Route::post('/heartbeat', [PluginCallbackController::class, 'heartbeat'])->name('api.plugin.heartbeat');
    Route::post('/sync-logs', [PluginCallbackController::class, 'syncLogs'])->name('api.plugin.sync-logs');
    Route::post('/sync-wp-credentials', [PluginCallbackController::class, 'syncWpCredentials'])->name('api.plugin.sync-wp-credentials');
    Route::post('/update/check', [PluginCallbackController::class, 'checkUpdate'])->name('api.plugin.update.check');
    Route::get('/update/download/{release}', [PluginCallbackController::class, 'downloadUpdate'])->name('api.plugin.update.download');
});

Route::post('/v1/system/github-webhook', [GitHubWebhookController::class, 'handle'])
    ->middleware('throttle:plugin-api')
    ->name('api.system.github-webhook');

// Shopify App Real-Time & Mandatory GDPR Compliance Webhooks (verified via X-Shopify-Hmac-Sha256)
Route::prefix('v1/shopify')->middleware('throttle:plugin-api')->group(function (): void {
    Route::post('/webhooks', [ShopifyWebhookController::class, 'handle'])->name('api.shopify.webhooks');
    Route::post('/gdpr', [ShopifyWebhookController::class, 'gdpr'])->name('api.shopify.gdpr');
});
