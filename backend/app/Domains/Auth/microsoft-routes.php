<?php

use App\Domains\Auth\Http\Microsoft\LinkMicrosoftController;
use App\Domains\Auth\Http\Microsoft\MicrosoftLoginSetupController;
use App\Domains\Auth\Http\Microsoft\MicrosoftSignInController;
use Illuminate\Support\Facades\Route;

// "Inloggen met Microsoft" (ADR 0182, Melding: TAK-0574). Public, because nobody is signed in yet: strictly limited.
Route::middleware('throttle:60,1,microsoft-status')->get('/auth/microsoft', [MicrosoftSignInController::class, 'show'])->name('microsoft.show');
Route::middleware('throttle:10,1,microsoft-sign-in')->group(function (): void {
    Route::post('/auth/microsoft', [MicrosoftSignInController::class, 'start'])->name('microsoft.start');
});
Route::middleware('throttle:10,1,microsoft-complete')->group(function (): void {
    Route::post('/auth/microsoft/complete', [MicrosoftSignInController::class, 'complete'])->name('microsoft.complete');
});

// Mijn profiel: the own link. Making one checks password and code: the tight limit of the other two-step changes, shared with them.
Route::middleware(['auth:sanctum', 'throttle:60,1'])->get('/account/microsoft', [LinkMicrosoftController::class, 'show'])->name('account.microsoft');
Route::middleware(['auth:sanctum', 'throttle:5,15,account-two-factor'])->post('/account/microsoft', [LinkMicrosoftController::class, 'store'])->name('account.microsoft.store');
Route::middleware(['auth:sanctum', 'throttle:10,1'])->delete('/account/microsoft', [LinkMicrosoftController::class, 'destroy'])->name('account.microsoft.destroy');

// Beheer > Koppelingen > Microsoft (inloggen). Changing it is only for `beheer`: who controls it decides who gets in.
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:instellingen'])->get('/admin/microsoft-login', [MicrosoftLoginSetupController::class, 'show'])->name('microsoft-login.show');
Route::middleware(['auth:sanctum', 'throttle:10,60,microsoft-login-setup', 'right:beheer'])->post('/admin/microsoft-login/setup', [MicrosoftLoginSetupController::class, 'start'])->name('microsoft-login.setup.start');
Route::middleware(['auth:sanctum', 'throttle:30,1,microsoft-login-setup-poll', 'right:beheer'])->group(function (): void {
    Route::post('/admin/microsoft-login/setup/{id}/poll', [MicrosoftLoginSetupController::class, 'poll'])->where('id', '[a-z0-9]{32}')->name('microsoft-login.setup.poll');
    Route::delete('/admin/microsoft-login/setup/{id}', [MicrosoftLoginSetupController::class, 'cancel'])->where('id', '[a-z0-9]{32}')->name('microsoft-login.setup.cancel');
});
