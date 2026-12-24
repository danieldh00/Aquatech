<?php

use App\Domains\Logboek\Http\ExportLogController;
use App\Domains\Logboek\Http\ListLogController;
use Illuminate\Support\Facades\Route;

/* Logboek: Beheer > Systeem > Logboeken. Read only, right `systeem`. */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:systeem'])->prefix('admin/logs')->group(function (): void {
    Route::get('/', ListLogController::class)->name('logboek.index');
});
Route::middleware(['auth:sanctum', 'throttle:20,1', 'right:systeem'])->get('admin/logs.xlsx', ExportLogController::class)->name('logboek.export');
