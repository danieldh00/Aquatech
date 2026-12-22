<?php

use App\Domains\Webshop\Http\Returns\CompleteReturnController;
use App\Domains\Webshop\Http\Returns\DecideReturnController;
use App\Domains\Webshop\Http\Returns\ExportReturnsController;
use App\Domains\Webshop\Http\Returns\ListReturnsController;
use App\Domains\Webshop\Http\Returns\OrderRefundsController;
use App\Domains\Webshop\Http\Returns\RefundOrderController;
use App\Domains\Webshop\Http\Returns\ShowReturnController;
use Illuminate\Support\Facades\Route;

/*
 * Returns and refunds of webshop orders (ADR 0057, 0058).
 * - /api/webshop/returns and /api/webshop/orders/{order}/refunds: right `verkooporders`; paying money back
 *   (also while completing a return) needs `verkooporders.terugbetalen`.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:verkooporders'])->prefix('webshop')->group(function (): void {
    Route::get('/returns', ListReturnsController::class)->name('webshop.returns.index');
    Route::get('/returns/export', ExportReturnsController::class)->name('webshop.returns.export');
    Route::get('/returns/{return}', ShowReturnController::class)->whereUuid('return')->name('webshop.returns.show');
    Route::post('/returns/{return}/decision', DecideReturnController::class)->whereUuid('return')->middleware('right:verkooporders.retour')->name('webshop.returns.decide');
    Route::post('/returns/{return}/complete', CompleteReturnController::class)->whereUuid('return')->middleware('right:verkooporders.retour')->name('webshop.returns.complete');
    Route::get('/orders/{order}/refunds', OrderRefundsController::class)->whereUuid('order')->name('webshop.refunds.index');
    Route::post('/orders/{order}/refunds', RefundOrderController::class)->whereUuid('order')->middleware('right:verkooporders.terugbetalen')->name('webshop.refunds.store');
});
