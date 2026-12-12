<?php

use App\Domains\Webshop\Http\AuthenticateShopClient;
use App\Domains\Webshop\Http\CatalogueController;
use App\Domains\Webshop\Http\ListShopClientsController;
use App\Domains\Webshop\Http\PriceCartController;
use App\Domains\Webshop\Http\RevokeShopClientController;
use App\Domains\Webshop\Http\ShowArticleTermsController;
use App\Domains\Webshop\Http\ShowCategoryDiscountsController;
use App\Domains\Webshop\Http\StoreShopClientController;
use App\Domains\Webshop\Http\UpdateArticleTermsController;
use App\Domains\Webshop\Http\UpdateCategoryDiscountsController;
use Illuminate\Support\Facades\Route;

/*
 * Webshop (ADR 0045). Two kinds of callers:
 * - /api/shop/*: the server-rendered shop, server to server with a shop-client token (no user session);
 * - /api/webshop/*: the app. Shop clients and category discounts need `beheer`, the terms of an article `voorraad`.
 */
Route::middleware([AuthenticateShopClient::class, 'throttle:600,1'])->prefix('shop')->group(function (): void {
    Route::get('/catalogue', CatalogueController::class)->name('shop.catalogue');
    Route::post('/prices', PriceCartController::class)->name('shop.prices');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('webshop')->group(function (): void {
    Route::get('/clients', ListShopClientsController::class)->name('webshop.clients.index');
    Route::post('/clients', StoreShopClientController::class)->name('webshop.clients.store');
    Route::post('/clients/{client}/revoke', RevokeShopClientController::class)->whereUuid('client')->name('webshop.clients.revoke');
    Route::get('/category-discounts', ShowCategoryDiscountsController::class)->name('webshop.category-discounts.show');
    Route::put('/category-discounts', UpdateCategoryDiscountsController::class)->name('webshop.category-discounts.update');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:voorraad'])->prefix('webshop')->group(function (): void {
    Route::get('/articles/{article}/terms', ShowArticleTermsController::class)->whereUuid('article')->name('webshop.article-terms.show');
    Route::put('/articles/{article}/terms', UpdateArticleTermsController::class)->whereUuid('article')->name('webshop.article-terms.update');
});
