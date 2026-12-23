<?php

use App\Domains\Guides\Http\ListGuidesController;
use Illuminate\Support\Facades\Route;

/* The page Handleidingen, on the test environment only (Melding: TAK-0401). Texts of the release, no organisation data. */
Route::middleware(['auth:sanctum', 'throttle:60,1'])->get('/guides', ListGuidesController::class)->name('guides.index');
