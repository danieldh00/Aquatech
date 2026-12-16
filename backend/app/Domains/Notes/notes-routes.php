<?php

use App\Domains\Notes\Http\NotesController;
use Illuminate\Support\Facades\Route;

/* Own tasks and notes in the mobile app (Melding: TAK-0036): right Mobiele app: taken en notities, module part on. */
Route::middleware(['auth:sanctum', 'throttle:120,1,notities', 'right:pwa.notities', 'module:pwa-notities'])->prefix('notes')->group(function (): void {
    Route::get('/', [NotesController::class, 'index'])->name('notes.index');
    Route::patch('/{note}', [NotesController::class, 'update'])->whereUuid('note')->name('notes.update');
    Route::delete('/{note}', [NotesController::class, 'destroy'])->whereUuid('note')->name('notes.destroy');
    Route::get('/{note}/photo', [NotesController::class, 'photo'])->whereUuid('note')->name('notes.photo');
});
// Adding may carry a photo of up to 3 MB, so its own limit of 30 per minute per user.
Route::middleware(['auth:sanctum', 'throttle:30,1,notities-toevoegen', 'right:pwa.notities', 'module:pwa-notities'])->prefix('notes')->group(function (): void {
    Route::post('/', [NotesController::class, 'store'])->name('notes.store');
});
