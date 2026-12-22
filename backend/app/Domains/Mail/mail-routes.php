<?php

use App\Domains\Mail\Http\GraphSetupController;
use App\Domains\Mail\Http\MailLayoutController;
use App\Domains\Mail\Http\MailTemplateController;
use App\Domains\Mail\Http\SendTestMailController;
use App\Domains\Mail\Http\ShowMailLogoController;
use App\Domains\Mail\Http\ShowMailStatusController;
use Illuminate\Support\Facades\Route;

/*
 * Beheer > Koppelingen > Microsoft 365 (ADR 0047): where the active Graph settings come from, and a test mail to the
 * signed-in administrator. The values themselves are general settings (PUT /api/admin/settings).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:instellingen'])->prefix('admin')->group(function (): void {
    Route::get('/mail', ShowMailStatusController::class)->name('mail.status');
    Route::get('/mail-layout', [MailLayoutController::class, 'show'])->name('mail.layout.show');
    Route::get('/mail-templates', [MailTemplateController::class, 'index'])->name('mail.templates.index');
    Route::get('/mail-layout/preview/{token}', [MailLayoutController::class, 'previewPage'])->where('token', '[A-Za-z0-9]{40}')->name('mail.layout.preview-page');
});

Route::middleware(['auth:sanctum', 'throttle:30,1,mail-layout', 'right:instellingen'])->prefix('admin')->group(function (): void {
    Route::put('/mail-layout', [MailLayoutController::class, 'update'])->name('mail.layout.update');
    Route::post('/mail-layout/preview', [MailLayoutController::class, 'preview'])->name('mail.layout.preview');
    Route::put('/mail-templates/{key}', [MailTemplateController::class, 'update'])->where('key', '[a-z_]+')->name('mail.templates.update');
    Route::delete('/mail-templates/{key}', [MailTemplateController::class, 'destroy'])->where('key', '[a-z_]+')->name('mail.templates.destroy');
    Route::post('/mail-templates/{key}/preview', [MailTemplateController::class, 'preview'])->where('key', '[a-z_]+')->name('mail.templates.preview');
});

Route::middleware(['auth:sanctum', 'throttle:5,10,mail-test', 'right:instellingen'])->prefix('admin')->group(function (): void {
    Route::post('/mail/test', SendTestMailController::class)->name('mail.test');
    Route::post('/mail-layout/test', [MailLayoutController::class, 'test'])->name('mail.layout.test');
});

// Beheer > Koppelingen > Microsoft 365: automatic setup of the app registration via a Microsoft sign-in (device code).
// Only for `beheer`: whoever controls the mailbox can read the links with which a new administrator sets a password.
Route::middleware(['auth:sanctum', 'throttle:10,60,mail-graph-setup', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::post('/mail/graph-setup', [GraphSetupController::class, 'start'])->name('mail.graph-setup.start');
});

Route::middleware(['auth:sanctum', 'throttle:30,1,mail-graph-setup-poll', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::post('/mail/graph-setup/{id}/poll', [GraphSetupController::class, 'poll'])->where('id', '[a-z0-9]{32}')->name('mail.graph-setup.poll');
    Route::delete('/mail/graph-setup/{id}', [GraphSetupController::class, 'cancel'])->where('id', '[a-z0-9]{32}')->name('mail.graph-setup.cancel');
});

// Public on purpose: mail clients fetch the logo without a session. Only the current logo, by the hash of its bytes.
Route::middleware('throttle:120,1,mail-logo')->get('/mail-logo/{hash}.png', ShowMailLogoController::class)->where('hash', '[a-f0-9]{40}')->name('mail.logo');
