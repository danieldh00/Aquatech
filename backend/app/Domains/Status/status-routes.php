<?php

use App\Domains\Status\ShowTakeoverController;
use App\Domains\Status\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('/status', StatusController::class)
    ->middleware('throttle:60,1')
    ->name('status');

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('admin')->group(function (): void {
    Route::get('/overname', ShowTakeoverController::class)->name('takeover.status');
});
