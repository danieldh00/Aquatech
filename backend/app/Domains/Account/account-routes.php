<?php

use App\Domains\Account\EndOtherSessionsController;
use App\Domains\Account\MeController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
    Route::get('/me', MeController::class)->name('account.me');
});

// "Overal elders uitloggen" (ADR 0013): only ever reduces access, so no password confirmation; a tight limit instead.
Route::middleware(['auth:sanctum', 'throttle:5,1,account-sessions'])->group(function (): void {
    Route::post('/account/sessions/end-others', EndOtherSessionsController::class)->name('account.sessions.end-others');
});
