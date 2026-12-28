<?php

use App\Domains\Account\DisableTwoFactorController;
use App\Domains\Account\EndOtherSessionsController;
use App\Domains\Account\MeController;
use App\Domains\Account\ProfileController;
use App\Domains\Account\RenewRecoveryCodesController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'throttle:60,1'])->group(function (): void {
    Route::get('/me', MeController::class)->name('account.me');
    Route::get('/account/profile', [ProfileController::class, 'show'])->name('account.profile');
});

// Changing the e-mail address (= sign-in name) checks the current password: tight limit against guessing.
Route::middleware(['auth:sanctum', 'throttle:5,15,account-profile'])->group(function (): void {
    Route::put('/account/profile', [ProfileController::class, 'update'])->name('account.profile.update');
});

// "Overal elders uitloggen" (ADR 0013): only ever reduces access, so no password confirmation; a tight limit instead.
Route::middleware(['auth:sanctum', 'throttle:5,1,account-sessions'])->group(function (): void {
    Route::post('/account/sessions/end-others', EndOtherSessionsController::class)->name('account.sessions.end-others');
});

// Turning the own 2FA off and new recovery codes need password + code: one tight limit against guessing for both.
Route::middleware(['auth:sanctum', 'throttle:5,15,account-two-factor'])->group(function (): void {
    Route::post('/account/two-factor/disable', DisableTwoFactorController::class)->name('account.two-factor.disable');
    Route::post('/account/two-factor/recovery-codes', RenewRecoveryCodesController::class)->name('account.two-factor.recovery-codes');
});
