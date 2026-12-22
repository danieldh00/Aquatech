<?php

use App\Domains\CustomerNotes\Http\CustomerNotesController;
use Illuminate\Support\Facades\Route;

/*
 * Customer notes (Melding: TAK-0343). Reading: `klanten.inzien`; handling: `klanten.bewerken`; writing from the mobile app also `mobiel.klanten`.
 * Every route needs the module part `pwa-klantnotities`.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,klantnotities', 'module:pwa-klantnotities'])->group(function (): void {
    Route::middleware('right:klanten')->group(function (): void {
        Route::get('/customers/{customer}/notes', [CustomerNotesController::class, 'forCustomer'])->whereUuid('customer')->name('customer-notes.customer');
        Route::get('/customer-notes', [CustomerNotesController::class, 'inbox'])->name('customer-notes.index');
        Route::get('/customer-notes/counts', [CustomerNotesController::class, 'counts'])->name('customer-notes.counts');
        Route::post('/customer-notes/{note}/handle', [CustomerNotesController::class, 'handle'])->whereUuid('note')->name('customer-notes.handle');
    });
    Route::middleware(['right:mobiel.klanten', 'right:klanten'])->group(function (): void {
        Route::get('/customer-notes/colleagues', [CustomerNotesController::class, 'colleagues'])->name('customer-notes.colleagues');
        Route::post('/customers/{customer}/notes', [CustomerNotesController::class, 'store'])->whereUuid('customer')->name('customer-notes.store');
    });
});
