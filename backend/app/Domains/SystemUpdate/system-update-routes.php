<?php

use App\Domains\SystemUpdate\Http\SystemUpdateController;
use Illuminate\Support\Facades\Route;

/*
 * Updating from the app (ADR 0147): Beheer > Systeem > Updates, right `systeem`. Starting an update has a tight limit
 * (the own password is asked again); the other changes have a looser one.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:systeem'])->prefix('admin/system-update')->group(function (): void {
    Route::get('/', [SystemUpdateController::class, 'show'])->name('system-update.show');
    Route::post('/check', [SystemUpdateController::class, 'check'])->name('system-update.check');
    Route::delete('/request', [SystemUpdateController::class, 'cancel'])->name('system-update.cancel');
    Route::put('/auto', [SystemUpdateController::class, 'auto'])->name('system-update.auto');
    Route::put('/window', [SystemUpdateController::class, 'window'])->name('system-update.window');
});
Route::middleware(['auth:sanctum', 'throttle:5,15,system-update', 'right:systeem'])->post('admin/system-update', [SystemUpdateController::class, 'install'])->name('system-update.install');
