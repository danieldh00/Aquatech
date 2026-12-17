<?php

use App\Domains\Status\HealthController;
use App\Domains\Status\ShowTakeoverController;
use App\Domains\Status\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('/status', StatusController::class)
    ->middleware('throttle:60,1')
    ->name('status');

// The old app's public health address, answered here (Melding: TAK-0183).
Route::get('/health', HealthController::class)
    ->middleware('throttle:60,1')
    ->name('health');

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::get('/overname', ShowTakeoverController::class)->name('takeover.status');
});
