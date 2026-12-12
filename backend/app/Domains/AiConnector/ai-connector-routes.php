<?php

use App\Domains\AiConnector\Http\AuthorizationServerMetadataController;
use App\Domains\AiConnector\Http\AuthorizeController;
use App\Domains\AiConnector\Http\DecideConsentController;
use App\Domains\AiConnector\Http\ListConnectionsController;
use App\Domains\AiConnector\Http\ProtectedResourceMetadataController;
use App\Domains\AiConnector\Http\RegisterClientController;
use App\Domains\AiConnector\Http\RevokeConnectionController;
use App\Domains\AiConnector\Http\RevokeTokenController;
use App\Domains\AiConnector\Http\ShowConsentController;
use App\Domains\AiConnector\Http\TokenController;
use Illuminate\Support\Facades\Route;

/*
 * AI connection (ADR 0024). The OAuth endpoints are public: AI apps call them. Outside Laravel they keep the
 * addresses of the old application (/.well-known/..., /app/oauth/...); nginx maps those here (Endpoints).
 */
Route::prefix('oauth')->group(function (): void {
    Route::middleware('throttle:60,1,oauth-metadata')->group(function (): void {
        Route::get('/authorization-server', AuthorizationServerMetadataController::class)->name('oauth.metadata.server');
        Route::get('/protected-resource', ProtectedResourceMetadataController::class)->name('oauth.metadata.resource');
    });
    Route::post('/register', RegisterClientController::class)->middleware('throttle:30,60,oauth-register')->name('oauth.register');
    Route::get('/authorize', AuthorizeController::class)->middleware('throttle:60,1,oauth-authorize')->name('oauth.authorize');
    Route::middleware('throttle:120,15,oauth-token')->group(function (): void {
        Route::post('/token', TokenController::class)->name('oauth.token');
        Route::post('/revoke', RevokeTokenController::class)->name('oauth.revoke');
    });
});

/*
 * The SPA: the consent screen (/app/koppelen) and the screen AI-koppeling. Every signed-in user; the controllers
 * refuse customers, and only the right `beheer` sees and revokes the connections of others.
 */
Route::middleware(['auth:sanctum', 'throttle:30,1,ai-connector'])->prefix('ai-connector')->group(function (): void {
    Route::get('/requests/{pendingId}', ShowConsentController::class)->where('pendingId', '[A-Za-z0-9_-]{32}')->name('ai-connector.request');
    Route::post('/requests/{pendingId}', DecideConsentController::class)->where('pendingId', '[A-Za-z0-9_-]{32}')->name('ai-connector.decide');
    Route::get('/connections', ListConnectionsController::class)->name('ai-connector.connections');
    Route::delete('/connections/{grant}', RevokeConnectionController::class)->whereUuid('grant')->name('ai-connector.revoke');
});
