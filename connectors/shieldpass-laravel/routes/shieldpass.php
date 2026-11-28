<?php

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Support\Facades\Route;
use ShieldPass\LaravelConnect\Http\Controllers\ShieldPassConnectorController;
use ShieldPass\LaravelConnect\Http\Middleware\VerifyShieldPassSignature;

$prefix = trim((string) config('shieldpass-connect.route_prefix', 'shieldpass'), '/');

// Single-use HMAC-signed SSO handoff (POSTed cross-origin from ShieldPass; protected by signed token + atomic JTI)
Route::middleware(['web'])
    ->withoutMiddleware([PreventRequestForgery::class, ValidateCsrfToken::class, VerifyCsrfToken::class])
    ->post("/{$prefix}/sso/callback", [ShieldPassConnectorController::class, 'ssoCallback'])
    ->name('shieldpass.sso.callback');

// Signed server-to-server management API endpoints
Route::prefix("/{$prefix}/v1")->group(function (): void {
    Route::post('/verify', [ShieldPassConnectorController::class, 'verify'])
        ->middleware(VerifyShieldPassSignature::class);
    Route::post('/health', [ShieldPassConnectorController::class, 'health'])
        ->middleware(VerifyShieldPassSignature::class);
    Route::post('/revoke', [ShieldPassConnectorController::class, 'revoke'])
        ->middleware(VerifyShieldPassSignature::class.':true');
    Route::post('/restore', [ShieldPassConnectorController::class, 'restore'])
        ->middleware(VerifyShieldPassSignature::class);
    Route::post('/provision-user', [ShieldPassConnectorController::class, 'provisionUser'])
        ->middleware(VerifyShieldPassSignature::class);
    Route::post('/rotate-secret', [ShieldPassConnectorController::class, 'rotateSecret'])
        ->middleware(VerifyShieldPassSignature::class.':false,true');
    Route::post('/disconnect', [ShieldPassConnectorController::class, 'disconnect'])
        ->middleware(VerifyShieldPassSignature::class.':true');
});
