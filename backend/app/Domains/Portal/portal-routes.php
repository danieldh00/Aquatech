<?php

use App\Domains\Portal\Http\PortalController;
use Illuminate\Support\Facades\Route;

/*
 * Mijn portaal (ADR 0083): only for a signed-in account with the right `portaal` (kind klant). The quote and invoice
 * routes also need their own module; reading a picture has a wider limit, because a dossier loads many thumbnails.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,portaal', 'right:portaal', 'module:portaal'])->prefix('portal')->group(function (): void {
    Route::get('/', [PortalController::class, 'overview'])->name('portal.overview');
    Route::get('/workorders/{id}', [PortalController::class, 'workOrder'])->whereUuid('id')->name('portal.workorder');
    Route::post('/workorders/{id}/appointment', [PortalController::class, 'appointment'])->whereUuid('id')->middleware('module:werkorders')->name('portal.appointment');
    Route::get('/quotes/{id}', [PortalController::class, 'quote'])->whereUuid('id')->middleware('module:offertes')->name('portal.quote');
    Route::post('/quotes/{id}/preview', [PortalController::class, 'quotePreview'])->whereUuid('id')->middleware('module:offertes')->name('portal.quote.preview');
    Route::get('/quotes/{id}/pdf', [PortalController::class, 'quotePdf'])->whereUuid('id')->middleware('module:offertes')->name('portal.quote.pdf');
    Route::get('/quotes/{id}/terms', [PortalController::class, 'quoteTerms'])->whereUuid('id')->middleware('module:offertes')->name('portal.quote.terms');
    Route::get('/invoices/{id}/pdf', [PortalController::class, 'invoicePdf'])->whereUuid('id')->middleware('module:facturen')->name('portal.invoice.pdf');
});

Route::middleware(['auth:sanctum', 'throttle:10,1,portaal-reactie', 'right:portaal', 'module:portaal', 'module:offertes'])->prefix('portal')->group(function (): void {
    Route::post('/quotes/{id}/respond', [PortalController::class, 'quoteRespond'])->whereUuid('id')->name('portal.quote.respond');
    Route::post('/quotes/{id}/renewal', [PortalController::class, 'quoteRenewal'])->whereUuid('id')->name('portal.quote.renewal');
});

Route::middleware(['auth:sanctum', 'throttle:600,1,portaal-foto', 'right:portaal', 'module:portaal'])->prefix('portal')->group(function (): void {
    Route::get('/workorders/{id}/photos/{photo}', [PortalController::class, 'photo'])->whereUuid(['id', 'photo'])->name('portal.photo');
});
