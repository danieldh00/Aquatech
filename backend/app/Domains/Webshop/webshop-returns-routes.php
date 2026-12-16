<?php

use App\Domains\Webshop\Http\AuthenticateShopClient;
use App\Domains\Webshop\Http\Returns\CompleteReturnController;
use App\Domains\Webshop\Http\Returns\DecideReturnController;
use App\Domains\Webshop\Http\Returns\ExportReturnsController;
use App\Domains\Webshop\Http\Returns\ListReturnsController;
use App\Domains\Webshop\Http\Returns\OrderRefundsController;
use App\Domains\Webshop\Http\Returns\RefundOrderController;
use App\Domains\Webshop\Http\Returns\RequestReturnController;
use App\Domains\Webshop\Http\Returns\ShopReturnsController;
use App\Domains\Webshop\Http\Returns\ShowReturnController;
use App\Domains\Webshop\Http\Returns\WithdrawReturnController;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use Illuminate\Support\Facades\Route;

/*
 * Returns and refunds of webshop orders (ADR 0057, 0058).
 * - /api/shop/orders/{order}/returns: the shop for its visitor (shop-client token, own customer or guest token);
 * - /api/webshop/returns and /api/webshop/orders/{order}/refunds: staff with `beheer`, as the orders themselves.
 */
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':returns,30,3000'])->prefix('shop/orders/{order}/returns')->whereUuid('order')->group(function (): void {
    Route::get('/', ShopReturnsController::class)->name('shop.returns.index');
    Route::post('/', RequestReturnController::class)->name('shop.returns.store');
    Route::post('/{return}/withdraw', WithdrawReturnController::class)->whereUuid('return')->name('shop.returns.withdraw');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('webshop')->group(function (): void {
    Route::get('/returns', ListReturnsController::class)->name('webshop.returns.index');
    Route::get('/returns/export', ExportReturnsController::class)->name('webshop.returns.export');
    Route::get('/returns/{return}', ShowReturnController::class)->whereUuid('return')->name('webshop.returns.show');
    Route::post('/returns/{return}/decision', DecideReturnController::class)->whereUuid('return')->name('webshop.returns.decide');
    Route::post('/returns/{return}/complete', CompleteReturnController::class)->whereUuid('return')->name('webshop.returns.complete');
    Route::get('/orders/{order}/refunds', OrderRefundsController::class)->whereUuid('order')->name('webshop.refunds.index');
    Route::post('/orders/{order}/refunds', RefundOrderController::class)->whereUuid('order')->name('webshop.refunds.store');
});
