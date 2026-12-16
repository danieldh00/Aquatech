<?php

use App\Domains\Webshop\ShippingClasses\Http\ArticleShippingClassController;
use App\Domains\Webshop\ShippingClasses\Http\ShippingClassesController;
use Illuminate\Support\Facades\Route;

/*
 * Shipping classes of the webshop (Melding: TAK-0080, ADR 0152): the classes, island postcodes and category defaults
 * in Beheer > Webshop > Verzenden (right `beheer`), and the class per article on the article screen (right `voorraad`,
 * like the rest of that screen). The module switches follow the paths (ModuleRoutes).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('webshop')->group(function (): void {
    Route::get('/shipping-classes', [ShippingClassesController::class, 'show'])->name('webshop.shipping-classes.show');
    Route::put('/shipping-classes', [ShippingClassesController::class, 'update'])->name('webshop.shipping-classes.update');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:voorraad'])->prefix('articles')->group(function (): void {
    Route::get('/{article}/shipping-class', [ArticleShippingClassController::class, 'show'])->whereUuid('article')->name('articles.shipping-class.show');
    Route::put('/{article}/shipping-class', [ArticleShippingClassController::class, 'update'])->whereUuid('article')->name('articles.shipping-class.update');
});
