<?php

use App\Domains\Articles\Http\ArchiveArticleController;
use App\Domains\Articles\Http\CatalogueController;
use App\Domains\Articles\Http\CodeProposalController;
use App\Domains\Articles\Http\DeleteArticleController;
use App\Domains\Articles\Http\DeleteBrandController;
use App\Domains\Articles\Http\DeleteCategoryController;
use App\Domains\Articles\Http\DeleteKindController;
use App\Domains\Articles\Http\DeleteUnitController;
use App\Domains\Articles\Http\ListArticlesController;
use App\Domains\Articles\Http\RestoreArticleController;
use App\Domains\Articles\Http\ShowArticleController;
use App\Domains\Articles\Http\ShowPriceSettingsController;
use App\Domains\Articles\Http\StoreArticleController;
use App\Domains\Articles\Http\StoreBrandController;
use App\Domains\Articles\Http\StoreCategoryController;
use App\Domains\Articles\Http\StoreKindController;
use App\Domains\Articles\Http\StoreSubItemController;
use App\Domains\Articles\Http\StoreUnitController;
use App\Domains\Articles\Http\UpdateAliasesController;
use App\Domains\Articles\Http\UpdateArticleController;
use App\Domains\Articles\Http\UpdateArticleSuppliersController;
use App\Domains\Articles\Http\UpdateBrandController;
use App\Domains\Articles\Http\UpdateCategoryController;
use App\Domains\Articles\Http\UpdateKindController;
use App\Domains\Articles\Http\UpdatePackagingsController;
use App\Domains\Articles\Http\UpdatePriceSettingsController;
use Illuminate\Support\Facades\Route;

/*
 * Articles: the catalogue with groups and sub-articles, speaking codes, old numbers, suppliers, packagings,
 * categories, brands, kinds, units and the price factor (ADR 0021). Everything needs the right `voorraad`, as in the
 * old application; changing the price settings needs `beheer`.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:voorraad'])->prefix('articles')->group(function (): void {
    Route::get('/', ListArticlesController::class)->name('articles.index');
    Route::post('/', StoreArticleController::class)->name('articles.store');
    Route::get('/catalogue', CatalogueController::class)->name('articles.catalogue');
    Route::get('/code-proposal', CodeProposalController::class)->name('articles.code-proposal');

    Route::get('/{article}', ShowArticleController::class)->whereUuid('article')->name('articles.show');
    Route::put('/{article}', UpdateArticleController::class)->whereUuid('article')->name('articles.update');
    Route::delete('/{article}', DeleteArticleController::class)->whereUuid('article')->name('articles.destroy');
    Route::post('/{article}/archive', ArchiveArticleController::class)->whereUuid('article')->name('articles.archive');
    Route::post('/{article}/restore', RestoreArticleController::class)->whereUuid('article')->name('articles.restore');
    Route::post('/{article}/sub-items', StoreSubItemController::class)->whereUuid('article')->name('articles.sub-items.store');
    Route::put('/{article}/aliases', UpdateAliasesController::class)->whereUuid('article')->name('articles.aliases.update');
    Route::put('/{article}/suppliers', UpdateArticleSuppliersController::class)->whereUuid('article')->name('articles.suppliers.update');
    Route::put('/{article}/packagings', UpdatePackagingsController::class)->whereUuid('article')->name('articles.packagings.update');

    Route::post('/categories', StoreCategoryController::class)->name('articles.categories.store');
    Route::put('/categories/{category}', UpdateCategoryController::class)->whereUuid('category')->name('articles.categories.update');
    Route::delete('/categories/{category}', DeleteCategoryController::class)->whereUuid('category')->name('articles.categories.destroy');

    Route::post('/brands', StoreBrandController::class)->name('articles.brands.store');
    Route::put('/brands/{brand}', UpdateBrandController::class)->whereUuid('brand')->name('articles.brands.update');
    Route::delete('/brands/{brand}', DeleteBrandController::class)->whereUuid('brand')->name('articles.brands.destroy');

    Route::post('/kinds', StoreKindController::class)->name('articles.kinds.store');
    Route::put('/kinds/{kind}', UpdateKindController::class)->whereUuid('kind')->name('articles.kinds.update');
    Route::delete('/kinds/{kind}', DeleteKindController::class)->whereUuid('kind')->name('articles.kinds.destroy');

    Route::post('/units', StoreUnitController::class)->name('articles.units.store');
    Route::delete('/units/{unit}', DeleteUnitController::class)->whereUuid('unit')->name('articles.units.destroy');

    Route::get('/price-settings', ShowPriceSettingsController::class)->name('articles.price-settings.show');
});

Route::middleware(['auth:sanctum', 'throttle:30,1', 'right:beheer'])->prefix('articles')->group(function (): void {
    Route::put('/price-settings', UpdatePriceSettingsController::class)->name('articles.price-settings.update');
});
