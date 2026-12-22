<?php

use App\Domains\Invoices\Visma\Http\ConnectVismaController;
use App\Domains\Invoices\Visma\Http\DisconnectVismaController;
use App\Domains\Invoices\Visma\Http\PushVismaInvoiceController;
use App\Domains\Invoices\Visma\Http\ShowVismaController;
use App\Domains\Invoices\Visma\Http\ShowVismaInvoiceController;
use App\Domains\Invoices\Visma\Http\SyncVismaController;
use App\Domains\Invoices\Visma\Http\UpdateVismaAppController;
use App\Domains\Invoices\Visma\Http\UpdateVismaControlsController;
use App\Domains\Invoices\Visma\Http\UpdateVismaSettingsController;
use App\Domains\Invoices\Visma\Http\VismaCallbackController;
use App\Domains\Invoices\Visma\Http\VismaLogController;
use App\Domains\Invoices\Visma\Http\VismaOptionsController;
use Illuminate\Support\Facades\Route;

/*
 * Visma eAccounting (ADR 0051), Beheer > Visma. Right `facturen`, as in the old app; writing is refused while the
 * module Visma is off. Calls that reach Visma have a tight limit of their own.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:facturen', 'module:visma'])->prefix('visma')->group(function (): void {
    Route::get('/', ShowVismaController::class)->name('visma.show');
    Route::get('/log', VismaLogController::class)->name('visma.log');
    Route::put('/settings', UpdateVismaSettingsController::class)->middleware('right:facturen.volledig')->name('visma.settings');
    Route::put('/controls', UpdateVismaControlsController::class)->middleware('right:facturen.volledig')->name('visma.controls');
    Route::put('/app', UpdateVismaAppController::class)->middleware('right:facturen.volledig')->name('visma.app');
    Route::get('/invoices/{invoice}', ShowVismaInvoiceController::class)->whereUuid('invoice')->name('visma.invoice');
});

Route::middleware(['auth:sanctum', 'throttle:10,1,visma', 'right:facturen', 'module:visma'])->prefix('visma')->group(function (): void {
    Route::get('/options', VismaOptionsController::class)->name('visma.options');
    Route::post('/connect', ConnectVismaController::class)->middleware('right:facturen.volledig')->name('visma.connect');
    Route::post('/callback', VismaCallbackController::class)->middleware('right:facturen.volledig')->name('visma.callback');
    Route::post('/disconnect', DisconnectVismaController::class)->middleware('right:facturen.volledig')->name('visma.disconnect');
    Route::post('/sync', SyncVismaController::class)->middleware('right:facturen.boekhouding')->name('visma.sync');
    Route::post('/invoices/{invoice}', PushVismaInvoiceController::class)->whereUuid('invoice')->middleware('right:facturen.boekhouding')->name('visma.invoice.push');
});
