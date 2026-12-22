<?php

use App\Domains\Webshop\ShippingClasses\Http\ArticleShippingClassController;
use App\Domains\Webshop\ShippingClasses\Http\CalculateShippingController;
use App\Domains\Webshop\ShippingClasses\Http\ShippingClassesController;
use Illuminate\Support\Facades\Route;

/*
 * Shipping classes of the webshop (Melding: TAK-0080, ADR 0152): the classes, island postcodes and category defaults
 * in Beheer > Webshop > Verzenden (right `instellingen`), and the class per article on the article screen (right `artikelen`,
 * like the rest of that screen). The module switches follow the paths (ModuleRoutes). The editors of quotes (right
 * `offertes`) and manual orders (right `verkooporders`, like that screen) calculate the class cost of their lines.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:instellingen'])->prefix('webshop')->group(function (): void {
    Route::get('/shipping-classes', [ShippingClassesController::class, 'show'])->name('webshop.shipping-classes.show');
    Route::put('/shipping-classes', [ShippingClassesController::class, 'update'])->name('webshop.shipping-classes.update');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:artikelen'])->prefix('articles')->group(function (): void {
    Route::get('/{article}/shipping-class', [ArticleShippingClassController::class, 'show'])->whereUuid('article')->name('articles.shipping-class.show');
    Route::put('/{article}/shipping-class', [ArticleShippingClassController::class, 'update'])->whereUuid('article')->name('articles.shipping-class.update');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:offertes', 'module:offertes'])->prefix('quotes')->group(function (): void {
    Route::post('/shipping-class', CalculateShippingController::class)->withoutMiddleware('right:offertes')->middleware('right:offertes.inzien')->name('quotes.shipping-class');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:verkooporders'])->prefix('webshop')->group(function (): void {
    Route::post('/manual-orders/shipping-class', CalculateShippingController::class)->name('webshop.manual-orders.shipping-class');
});
