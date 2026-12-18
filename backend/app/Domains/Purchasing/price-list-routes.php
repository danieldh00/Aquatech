<?php

use App\Domains\Purchasing\Http\DeletePriceChangeController;
use App\Domains\Purchasing\Http\ListPriceChangesController;
use App\Domains\Purchasing\Http\ShowArticlePriceHistoryController;
use App\Domains\Purchasing\Http\ShowDiscountRulesController;
use App\Domains\Purchasing\Http\StoreArticlePriceController;
use App\Domains\Purchasing\Http\UpdateDiscountRulesController;
use Illuminate\Support\Facades\Route;

/*
 * Price lists of suppliers, the rest (ADR 0127): discount rules per supplier and the prices that wait for their
 * effective date. Right `voorraad`, as the price list itself.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1,purchasing-price-lists', 'right:voorraad'])->prefix('purchasing')->group(function (): void {
    Route::get('/price-changes', ListPriceChangesController::class)->name('purchasing.price-changes.index');
    Route::delete('/price-changes/{change}', DeletePriceChangeController::class)->whereUuid('change')->name('purchasing.price-changes.destroy');
    Route::post('/articles/{article}/prices', StoreArticlePriceController::class)->whereUuid('article')->name('purchasing.articles.prices.store');
    Route::get('/articles/{article}/price-history', ShowArticlePriceHistoryController::class)->whereUuid('article')->name('purchasing.articles.prices.history');
    Route::get('/suppliers/{supplier}/discount-rules', ShowDiscountRulesController::class)->whereUuid('supplier')->name('purchasing.discount-rules.show');
    Route::put('/suppliers/{supplier}/discount-rules', UpdateDiscountRulesController::class)->whereUuid('supplier')->name('purchasing.discount-rules.update');
});
