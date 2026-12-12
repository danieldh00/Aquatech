<?php

use App\Domains\Stock\Http\CountImportController;
use App\Domains\Stock\Http\ListMovementsController;
use App\Domains\Stock\Http\ListReservationsController;
use App\Domains\Stock\Http\ListStockController;
use App\Domains\Stock\Http\ShowStockArticleController;
use App\Domains\Stock\Http\StoreMovementController;
use App\Domains\Stock\Http\UpdateStockSettingsController;
use Illuminate\Support\Facades\Route;

/*
 * Stock (ADR 0030): stock per article, minimum and location, movements by hand (receipt, correction, count), the
 * movement log, reservations and the count from Excel. Everything needs the right `voorraad`, as in the old application.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,stock', 'right:voorraad'])->prefix('stock')->group(function (): void {
    Route::get('/', ListStockController::class)->name('stock.index');
    Route::get('/movements', ListMovementsController::class)->name('stock.movements.index');
    Route::get('/reservations', ListReservationsController::class)->name('stock.reservations.index');
    Route::get('/articles/{article}', ShowStockArticleController::class)->whereUuid('article')->name('stock.articles.show');
    Route::put('/articles/{article}/settings', UpdateStockSettingsController::class)->whereUuid('article')->name('stock.articles.settings');
    Route::post('/articles/{article}/movements', StoreMovementController::class)->whereUuid('article')->name('stock.articles.movements.store');
});

// A count from Excel books many articles at once: a tight limit per user, as in the old application (30 per hour).
Route::middleware(['auth:sanctum', 'throttle:30,60,stock-count-import', 'right:voorraad'])->prefix('stock')->group(function (): void {
    Route::post('/count-import', CountImportController::class)->name('stock.count-import');
});
