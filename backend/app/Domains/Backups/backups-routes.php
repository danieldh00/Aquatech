<?php

use App\Domains\Backups\Http\ConnectDriveController;
use App\Domains\Backups\Http\DisconnectDriveController;
use App\Domains\Backups\Http\DriveCallbackController;
use App\Domains\Backups\Http\ExportRestoreTestController;
use App\Domains\Backups\Http\RunCheckController;
use App\Domains\Backups\Http\ShowBackupsController;
use App\Domains\Backups\Http\ShowDriveController;
use App\Domains\Backups\Http\SyncDriveController;
use App\Domains\Backups\Http\TestDriveController;
use App\Domains\Backups\Http\UpdateCheckController;
use App\Domains\Backups\Http\UpdateDriveController;
use Illuminate\Support\Facades\Route;

/*
 * Back-ups (ADR 0114, 0115): Beheer > Systeem > Back-ups and Beheer > Koppelingen > Google Drive. Right `beheer` only.
 * Calls that reach Google or start a round have a tight limit of their own.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('admin/backups')->group(function (): void {
    Route::get('/', ShowBackupsController::class)->name('backups.show');
    Route::put('/check', UpdateCheckController::class)->name('backups.check.update');
    Route::get('/restore-test/export', ExportRestoreTestController::class)->name('backups.restore-test.export');
    Route::get('/drive', ShowDriveController::class)->name('backups.drive.show');
    Route::put('/drive', UpdateDriveController::class)->name('backups.drive.update');
});

Route::middleware(['auth:sanctum', 'throttle:10,1,backups-drive', 'right:beheer'])->prefix('admin/backups')->group(function (): void {
    Route::post('/check/run', RunCheckController::class)->name('backups.check.run');
    Route::post('/drive/connect', ConnectDriveController::class)->name('backups.drive.connect');
    Route::post('/drive/callback', DriveCallbackController::class)->name('backups.drive.callback');
    Route::post('/drive/disconnect', DisconnectDriveController::class)->name('backups.drive.disconnect');
    Route::post('/drive/sync', SyncDriveController::class)->name('backups.drive.sync');
    Route::post('/drive/test', TestDriveController::class)->name('backups.drive.test');
});
