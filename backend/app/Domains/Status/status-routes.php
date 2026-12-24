<?php

use App\Domains\Status\ReleaseController;
use App\Domains\Status\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('/status', StatusController::class)
    ->middleware('throttle:60,1')
    ->name('status');

// The release the server runs, for signed-in users (the mobile app's update check; Melding: TAK-0314).
Route::get('/release', ReleaseController::class)
    ->middleware(['auth:sanctum', 'throttle:60,1'])
    ->name('release');
