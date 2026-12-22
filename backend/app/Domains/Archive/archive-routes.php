<?php

use App\Domains\Archive\Http\ArchiveController;
use Illuminate\Support\Facades\Route;

/* Archief: Beheer > Systeem > Archief. Right `beheer`; removing for good is limited harder. */
Route::middleware(['auth:sanctum', 'right:systeem', 'throttle:60,1,archive'])->prefix('admin/archive')->group(function (): void {
    Route::get('/', [ArchiveController::class, 'counts'])->name('archive.counts');
    Route::get('list', [ArchiveController::class, 'list'])->name('archive.list');
    Route::post('preview', [ArchiveController::class, 'preview'])->name('archive.preview');
    Route::post('apply', [ArchiveController::class, 'apply'])->name('archive.apply');
    Route::post('restore', [ArchiveController::class, 'restore'])->name('archive.restore');
});
Route::middleware(['auth:sanctum', 'right:systeem.volledig', 'throttle:5,1,archive-purge'])->post('admin/archive/purge', [ArchiveController::class, 'purge'])->name('archive.purge');
