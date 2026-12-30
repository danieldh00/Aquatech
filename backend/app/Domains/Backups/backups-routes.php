<?php

use App\Domains\Backups\Http\BackupRestoreController;
use App\Domains\Backups\Http\ConnectDriveController;
use App\Domains\Backups\Http\DisconnectDriveController;
use App\Domains\Backups\Http\DriveCallbackController;
use App\Domains\Backups\Http\ExportRestoreTestController;
use App\Domains\Backups\Http\RecordRestoreController;
use App\Domains\Backups\Http\RequireSingleOrganisation;
use App\Domains\Backups\Http\RestoreLossController;
use App\Domains\Backups\Http\RunCheckController;
use App\Domains\Backups\Http\ShowBackupsController;
use App\Domains\Backups\Http\ShowDriveController;
use App\Domains\Backups\Http\SyncDriveController;
use App\Domains\Backups\Http\TestDriveController;
use App\Domains\Backups\Http\UpdateCheckController;
use App\Domains\Backups\Http\UpdateDriveController;
use App\Domains\Backups\Pull\Http\CopyResultController;
use App\Domains\Backups\Pull\Http\CreateBackupPullTokenController;
use App\Domains\Backups\Pull\Http\DownloadBackupController;
use App\Domains\Backups\Pull\Http\LatestBackupController;
use App\Domains\Backups\Pull\Http\RestoreTestResultController;
use App\Domains\Backups\Pull\Http\ShowBackupPullTokenController;
use App\Domains\Backups\Pull\RequireBackupPullToken;
use Illuminate\Support\Facades\Route;

/*
 * Back-ups (ADR 0114, 0115): Beheer > Systeem > Back-ups and Beheer > Koppelingen > Google Drive. Right `systeem`;
 * whatever reads or puts back data from a back-up (restore, records, uploads, pull token) stays with `beheer`: a restore
 * replaces users and roles too, so it is as powerful as managing them (ADR 0168).
 * Calls that reach Google or start a round have a tight limit of their own.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:systeem'])->prefix('admin/backups')->group(function (): void {
    Route::get('/', ShowBackupsController::class)->name('backups.show');
    Route::put('/check', UpdateCheckController::class)->name('backups.check.update');
    Route::get('/restore-test/export', ExportRestoreTestController::class)->name('backups.restore-test.export');
    Route::get('/drive', ShowDriveController::class)->name('backups.drive.show');
    Route::put('/drive', UpdateDriveController::class)->name('backups.drive.update');
});

Route::middleware(['auth:sanctum', 'throttle:10,1,backups-drive', 'right:systeem'])->prefix('admin/backups')->group(function (): void {
    Route::post('/check/run', RunCheckController::class)->name('backups.check.run');
    Route::post('/drive/connect', ConnectDriveController::class)->middleware('right:systeem.volledig')->name('backups.drive.connect');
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
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:systeem'])->prefix('admin/backups')->group(function (): void {
    Route::put('/schedule', [BackupRestoreController::class, 'schedule'])->middleware(RequireSingleOrganisation::class)->name('backups.schedule');
    Route::get('/restore/sources', [BackupRestoreController::class, 'sources'])->middleware('right:beheer')->name('backups.restore.sources');
    Route::get('/restore/loss', [RestoreLossController::class, 'show'])->middleware('right:beheer')->name('backups.restore.loss');
    Route::get('/restore/loss/export', [RestoreLossController::class, 'export'])->middleware('right:beheer')->name('backups.restore.loss.export');
    Route::get('/records', [RecordRestoreController::class, 'show'])->middleware('right:beheer')->name('backups.records.show');
    Route::get('/records/{kind}', [RecordRestoreController::class, 'search'])->middleware('right:beheer')->name('backups.records.search');
    Route::get('/records/{kind}/{id}', [RecordRestoreController::class, 'compare'])->middleware('right:beheer')->name('backups.records.compare');
});

Route::middleware(['auth:sanctum', 'throttle:10,1,backups-host', 'right:systeem', RequireSingleOrganisation::class])->prefix('admin/backups')->group(function (): void {
    Route::post('/run', [BackupRestoreController::class, 'run'])->name('backups.run');
    Route::post('/restore-test/run', [BackupRestoreController::class, 'test'])->name('backups.restore-test.run');
    Route::post('/restore/drive', [BackupRestoreController::class, 'fetchDrive'])->middleware('right:beheer')->name('backups.restore.drive');
    Route::post('/restore/uploads', [BackupRestoreController::class, 'startUpload'])->middleware('right:beheer')->name('backups.restore.uploads.start');
    Route::post('/restore/uploads/{id}/finish', [BackupRestoreController::class, 'finishUpload'])->middleware('right:beheer')->name('backups.restore.uploads.finish');
    Route::delete('/restore/uploads/{name}', [BackupRestoreController::class, 'removeUpload'])->middleware('right:beheer')->name('backups.restore.uploads.remove');
    Route::post('/records/close', [RecordRestoreController::class, 'close'])->middleware('right:beheer')->name('backups.records.close');
});

// A 4 GB file is 1024 pieces of 4 MB: generous, but still bounded per user.
Route::middleware(['auth:sanctum', 'throttle:600,1,backups-upload', 'right:beheer', RequireSingleOrganisation::class])
    ->put('admin/backups/restore/uploads/{id}', [BackupRestoreController::class, 'appendUpload'])->name('backups.restore.uploads.append');

Route::middleware(['auth:sanctum', 'throttle:5,15,backups-restore', 'right:beheer', RequireSingleOrganisation::class])->prefix('admin/backups')->group(function (): void {
    Route::post('/restore', [BackupRestoreController::class, 'restore'])->name('backups.restore');
    Route::post('/records/open', [RecordRestoreController::class, 'open'])->name('backups.records.open');
    Route::post('/records/{kind}/{id}', [RecordRestoreController::class, 'restore'])->name('backups.records.restore');
});

/*
 * Pull API for the restore test and the copies on the home Proxmox (ADR 0165, 0184, servertaak 0022, 0026): no user, only the dedicated bearer
 * token (60 calls a minute, file-cache limiter). It can read the newest encrypted backups and report a result,
 * nothing else. The token is made in Beheer > Systeem > Back-ups > Hersteltest; making it acts on the whole database,
 * so it also needs a single organisation.
 */
Route::middleware(RequireBackupPullToken::class)->prefix('backups')->group(function (): void {
    Route::get('/latest', LatestBackupController::class)->name('backups.pull.latest');
    Route::get('/files/{name}', DownloadBackupController::class)->where('name', '[A-Za-z0-9.-]{1,80}')->name('backups.pull.file');
    Route::post('/copy-result', CopyResultController::class)->name('backups.pull.copy-result');
    Route::post('/restore-test-result', RestoreTestResultController::class)->name('backups.pull.restore-test-result');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->get('admin/backups/pull-token', ShowBackupPullTokenController::class)->name('backups.pull-token.show');
Route::middleware(['auth:sanctum', 'throttle:6,1,backups-pull-token', 'right:beheer', RequireSingleOrganisation::class])
    ->post('admin/backups/pull-token', CreateBackupPullTokenController::class)->name('backups.pull-token.create');
