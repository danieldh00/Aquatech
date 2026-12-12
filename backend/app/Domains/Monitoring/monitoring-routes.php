<?php

use App\Domains\Monitoring\Http\ExportIncidentsController;
use App\Domains\Monitoring\Http\ListIncidentsController;
use App\Domains\Monitoring\Http\RunMonitoringController;
use App\Domains\Monitoring\Http\ShowMonitoringController;
use App\Domains\Monitoring\Http\TestMonitoringController;
use App\Domains\Monitoring\Http\UpdateMonitoringController;
use Illuminate\Support\Facades\Route;

/*
 * Bewaking (ADR 0116): Beheer > Systeem > Bewaking. Right `beheer` only. "Nu controleren" and the test notice reach
 * outside services and get a tight limit of their own.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('admin/monitoring')->group(function (): void {
    Route::get('/', ShowMonitoringController::class)->name('monitoring.show');
    Route::put('/config', UpdateMonitoringController::class)->name('monitoring.config.update');
    Route::get('/incidents', ListIncidentsController::class)->name('monitoring.incidents');
    Route::get('/incidents.xlsx', ExportIncidentsController::class)->name('monitoring.incidents.export');
});

Route::middleware(['auth:sanctum', 'throttle:6,1,monitoring-run', 'right:beheer'])->prefix('admin/monitoring')->group(function (): void {
    Route::post('/run', RunMonitoringController::class)->name('monitoring.run');
    Route::post('/test', TestMonitoringController::class)->name('monitoring.test');
});
