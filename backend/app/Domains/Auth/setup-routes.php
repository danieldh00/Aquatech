<?php

use App\Domains\Auth\Http\ShowSetupController;
use App\Domains\Auth\Http\StoreSetupController;
use Illuminate\Support\Facades\Route;

/*
 * First-start screen (no account exists yet): public, so strictly rate limited; the controller closes it as soon
 * as an account exists or when the server has no SETUP_CODE.
 */
Route::middleware('throttle:30,1')->get('/setup', ShowSetupController::class)->name('setup.show');
Route::middleware('throttle:5,15,setup')->post('/setup', StoreSetupController::class)->name('setup.store');
