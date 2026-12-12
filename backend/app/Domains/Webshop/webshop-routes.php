<?php

use App\Domains\Webshop\Http\AuthenticateShopClient;
use App\Domains\Webshop\Http\CatalogueController;
use App\Domains\Webshop\Http\ListShopClientsController;
use App\Domains\Webshop\Http\Orders\CancelOrderController;
use App\Domains\Webshop\Http\Orders\ListCustomerOrdersController;
use App\Domains\Webshop\Http\Orders\ListOrdersController;
use App\Domains\Webshop\Http\Orders\PaymentWebhookController;
use App\Domains\Webshop\Http\Orders\PlaceOrderController;
use App\Domains\Webshop\Http\Orders\ShowOrderController;
use App\Domains\Webshop\Http\Orders\ShowShopOrderController;
use App\Domains\Webshop\Http\Orders\StartPaymentController;
use App\Domains\Webshop\Http\Orders\SyncPaymentController;
use App\Domains\Webshop\Http\PriceCartController;
use App\Domains\Webshop\Http\RevokeShopClientController;
use App\Domains\Webshop\Http\ShowArticleTermsController;
use App\Domains\Webshop\Http\ShowCategoryDiscountsController;
use App\Domains\Webshop\Http\StoreShopClientController;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Domains\Webshop\Http\UpdateArticleTermsController;
use App\Domains\Webshop\Http\UpdateCategoryDiscountsController;
use Illuminate\Support\Facades\Route;

/*
 * Webshop (ADR 0045). Two kinds of callers:
 * - /api/shop/*: the server-rendered shop, server to server with a shop-client token (no user session); wrong tokens
 *   are limited per address in AuthenticateShopClient, the rest per visitor of the shop with a ceiling per client
 *   (ThrottleShopVisitors), because all visitors arrive from the one shop server;
 * - /api/public/webshop/*: the webhook of the payment provider (no session, no token, throttled; ADR 0046);
 * - /api/webshop/*: the app. Shop clients, category discounts and orders need `beheer` (as in the old app), the terms of an article `voorraad`.
 */
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':prices,300,20000'])->prefix('shop')->group(function (): void {
    Route::get('/catalogue', CatalogueController::class)->name('shop.catalogue');
    Route::post('/prices', PriceCartController::class)->name('shop.prices');
});

Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':orders,60,6000'])->prefix('shop')->group(function (): void {
    Route::post('/orders', PlaceOrderController::class)->name('shop.orders.store');
    Route::get('/orders/{order}', ShowShopOrderController::class)->whereUuid('order')->name('shop.orders.show');
    Route::post('/orders/{order}/payment', StartPaymentController::class)->whereUuid('order')->name('shop.orders.payment');
    Route::post('/orders/{order}/payment/sync', SyncPaymentController::class)->whereUuid('order')->name('shop.orders.payment-sync');
    Route::get('/customers/{customer}/orders', ListCustomerOrdersController::class)->whereUuid('customer')->name('shop.customer-orders');
});

Route::middleware(['throttle:60,1'])->prefix('public/webshop')->group(function (): void {
    Route::post('/payments/{order}', PaymentWebhookController::class)->whereUuid('order')->name('webshop.payments.webhook');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('webshop')->group(function (): void {
    Route::get('/clients', ListShopClientsController::class)->name('webshop.clients.index');
    Route::post('/clients', StoreShopClientController::class)->name('webshop.clients.store');
    Route::post('/clients/{client}/revoke', RevokeShopClientController::class)->whereUuid('client')->name('webshop.clients.revoke');
    Route::get('/category-discounts', ShowCategoryDiscountsController::class)->name('webshop.category-discounts.show');
    Route::put('/category-discounts', UpdateCategoryDiscountsController::class)->name('webshop.category-discounts.update');
    Route::get('/orders', ListOrdersController::class)->name('webshop.orders.index');
    Route::get('/orders/{order}', ShowOrderController::class)->whereUuid('order')->name('webshop.orders.show');
    Route::post('/orders/{order}/cancel', CancelOrderController::class)->whereUuid('order')->name('webshop.orders.cancel');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:voorraad'])->prefix('webshop')->group(function (): void {
    Route::get('/articles/{article}/terms', ShowArticleTermsController::class)->whereUuid('article')->name('webshop.article-terms.show');
    Route::put('/articles/{article}/terms', UpdateArticleTermsController::class)->whereUuid('article')->name('webshop.article-terms.update');
});
