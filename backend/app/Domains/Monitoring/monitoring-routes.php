<?php

use App\Domains\Monitoring\Health\Http\CreateHealthTokenController;
use App\Domains\Monitoring\Health\Http\ListHealthLogsController;
use App\Domains\Monitoring\Health\Http\ShowHealthController;
use App\Domains\Monitoring\Health\Http\ShowHealthTokenController;
use App\Domains\Monitoring\Health\RequireHealthToken;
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
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:systeem'])->prefix('admin/monitoring')->group(function (): void {
    Route::get('/', ShowMonitoringController::class)->name('monitoring.show');
    Route::put('/config', UpdateMonitoringController::class)->name('monitoring.config.update');
    Route::get('/incidents', ListIncidentsController::class)->name('monitoring.incidents');
    Route::get('/incidents.xlsx', ExportIncidentsController::class)->name('monitoring.incidents.export');
});

Route::middleware(['auth:sanctum', 'throttle:6,1,monitoring-run', 'right:systeem'])->prefix('admin/monitoring')->group(function (): void {
    Route::post('/run', RunMonitoringController::class)->name('monitoring.run');
    Route::post('/test', TestMonitoringController::class)->name('monitoring.test');
});

/*
 * Health API for the owner's dashboard, contract v1 (Melding: TAK-0314). Public at /health and /health/logs (nginx
 * hands them to these addresses); no session, only the bearer token. RequireHealthToken does the limit (60 a minute,
 * then 429; wrong tokens count too) and the token, both without the database.
 */
Route::middleware(RequireHealthToken::class)->prefix('health')->group(function (): void {
    Route::get('/', ShowHealthController::class)->name('health.show');
    Route::get('/logs', ListHealthLogsController::class)->name('health.logs');
});

// The token of the health API: Beheer > Systeem > Bewaking. Shown once when made; only its hash is stored.
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:systeem'])->get('/admin/health-token', ShowHealthTokenController::class)->name('health.token.show');
Route::middleware(['auth:sanctum', 'throttle:6,1,health-token', 'right:systeem'])->post('/admin/health-token', CreateHealthTokenController::class)->name('health.token.create');
