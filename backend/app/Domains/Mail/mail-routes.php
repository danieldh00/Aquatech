<?php

use App\Domains\Mail\Http\MailLayoutController;
use App\Domains\Mail\Http\SendTestMailController;
use App\Domains\Mail\Http\ShowMailStatusController;
use Illuminate\Support\Facades\Route;

/*
 * Beheer > Instellingen > E-mail (ADR 0047): where the active Graph settings come from, and a test mail to the
 * signed-in administrator. The values themselves are general settings (PUT /api/admin/settings).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::get('/mail', ShowMailStatusController::class)->name('mail.status');
    Route::get('/mail-layout', [MailLayoutController::class, 'show'])->name('mail.layout.show');
    Route::get('/mail-layout/preview/{token}', [MailLayoutController::class, 'previewPage'])->where('token', '[A-Za-z0-9]{40}')->name('mail.layout.preview-page');
});

Route::middleware(['auth:sanctum', 'throttle:30,1,mail-layout', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::put('/mail-layout', [MailLayoutController::class, 'update'])->name('mail.layout.update');
    Route::post('/mail-layout/preview', [MailLayoutController::class, 'preview'])->name('mail.layout.preview');
});

Route::middleware(['auth:sanctum', 'throttle:5,10,mail-test', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::post('/mail/test', SendTestMailController::class)->name('mail.test');
    Route::post('/mail-layout/test', [MailLayoutController::class, 'test'])->name('mail.layout.test');
});
