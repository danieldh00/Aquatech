<?php

use App\Domains\Push\Http\PushController;
use Illuminate\Support\Facades\Route;

/*
 * Push notifications in the mobile app (Melding: TAK-0146): right Mobiele app, and the module part Pushmeldingen on
 * for writing (reading the state still answers, with `on: false`, so the app can hide the screen).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1,push', 'right:mobiel.app', 'module:pwa-push'])->prefix('push')->group(function (): void {
    Route::get('/', [PushController::class, 'show'])->name('push.show');
    Route::post('/subscriptions', [PushController::class, 'subscribe'])->name('push.subscribe');
    Route::delete('/subscriptions', [PushController::class, 'unsubscribe'])->name('push.unsubscribe');
    Route::put('/preferences', [PushController::class, 'preferences'])->name('push.preferences');
});
// A test notification goes to every phone of the user: at most 5 per 10 minutes.
Route::middleware(['auth:sanctum', 'throttle:5,10,push-proef', 'right:mobiel.app', 'module:pwa-push'])->prefix('push')->group(function (): void {
    Route::post('/test', [PushController::class, 'test'])->name('push.test');
});
