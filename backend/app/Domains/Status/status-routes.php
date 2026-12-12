<?php

use App\Domains\Status\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('/status', StatusController::class)
    ->middleware('throttle:60,1')
    ->name('status');
