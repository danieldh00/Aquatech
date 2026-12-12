<?php

use App\Domains\Mail\Http\SendTestMailController;
use App\Domains\Mail\Http\ShowMailStatusController;
use Illuminate\Support\Facades\Route;

/*
 * Beheer > Instellingen > E-mail (ADR 0047): where the active Graph settings come from, and a test mail to the
 * signed-in administrator. The values themselves are general settings (PUT /api/admin/settings).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::get('/mail', ShowMailStatusController::class)->name('mail.status');
});

Route::middleware(['auth:sanctum', 'throttle:5,10,mail-test', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::post('/mail/test', SendTestMailController::class)->name('mail.test');
});
