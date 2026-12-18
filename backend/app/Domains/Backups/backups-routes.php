<?php

use App\Domains\Backups\Http\BackupRestoreController;
use App\Domains\Backups\Http\ConnectDriveController;
use App\Domains\Backups\Http\DisconnectDriveController;
use App\Domains\Backups\Http\DriveCallbackController;
use App\Domains\Backups\Http\ExportRestoreTestController;
use App\Domains\Backups\Http\RecordRestoreController;
use App\Domains\Backups\Http\RequireSingleOrganisation;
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

/*
 * Schedule, restoring and the restore test (ADR 0156). Reading and the schedule share the normal limit; a request to
 * the host (back-up now, test now) and fetching from Drive have a tight one; uploading pieces a generous one; steps
 * that overwrite live data (full restore, opening a source, putting a record back) ask the password again and have
 * the tightest limit. Every step that reaches the host acts on the whole database, so it also needs a single
 * organisation (RequireSingleOrganisation).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('admin/backups')->group(function (): void {
    Route::put('/schedule', [BackupRestoreController::class, 'schedule'])->middleware(RequireSingleOrganisation::class)->name('backups.schedule');
    Route::get('/restore/sources', [BackupRestoreController::class, 'sources'])->name('backups.restore.sources');
    Route::get('/records', [RecordRestoreController::class, 'show'])->name('backups.records.show');
    Route::get('/records/{kind}', [RecordRestoreController::class, 'search'])->name('backups.records.search');
    Route::get('/records/{kind}/{id}', [RecordRestoreController::class, 'compare'])->name('backups.records.compare');
});

Route::middleware(['auth:sanctum', 'throttle:10,1,backups-host', 'right:beheer', RequireSingleOrganisation::class])->prefix('admin/backups')->group(function (): void {
    Route::post('/run', [BackupRestoreController::class, 'run'])->name('backups.run');
    Route::post('/restore-test/run', [BackupRestoreController::class, 'test'])->name('backups.restore-test.run');
    Route::post('/restore/drive', [BackupRestoreController::class, 'fetchDrive'])->name('backups.restore.drive');
    Route::post('/restore/uploads', [BackupRestoreController::class, 'startUpload'])->name('backups.restore.uploads.start');
    Route::post('/restore/uploads/{id}/finish', [BackupRestoreController::class, 'finishUpload'])->name('backups.restore.uploads.finish');
    Route::delete('/restore/uploads/{name}', [BackupRestoreController::class, 'removeUpload'])->name('backups.restore.uploads.remove');
    Route::post('/records/close', [RecordRestoreController::class, 'close'])->name('backups.records.close');
});

// A 4 GB file is 1024 pieces of 4 MB: generous, but still bounded per user.
Route::middleware(['auth:sanctum', 'throttle:600,1,backups-upload', 'right:beheer', RequireSingleOrganisation::class])
    ->put('admin/backups/restore/uploads/{id}', [BackupRestoreController::class, 'appendUpload'])->name('backups.restore.uploads.append');

Route::middleware(['auth:sanctum', 'throttle:5,15,backups-restore', 'right:beheer', RequireSingleOrganisation::class])->prefix('admin/backups')->group(function (): void {
    Route::post('/restore', [BackupRestoreController::class, 'restore'])->name('backups.restore');
    Route::post('/records/open', [RecordRestoreController::class, 'open'])->name('backups.records.open');
    Route::post('/records/{kind}/{id}', [RecordRestoreController::class, 'restore'])->name('backups.records.restore');
});
