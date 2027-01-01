<?php

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Http\ContentController;
use App\Domains\Website\Builder\Http\BuilderController;
use App\Domains\Website\Images\ImagesController;
use Illuminate\Support\Facades\Route;

// Managing aquatechservice.nl in the Hub (ADR 0196): the right `website`. Its public pages are in routes/website.php.
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:website'])->prefix('website')->group(function (): void {
    Route::prefix('content/{kind}')->whereIn('kind', array_keys(ContentKind::ALL))->group(function (): void {
        Route::get('/', [ContentController::class, 'index'])->name('website.content.index');
        Route::post('/', [ContentController::class, 'store'])->name('website.content.store');
        Route::get('/new', [ContentController::class, 'create'])->name('website.content.create');
        Route::get('/{item}', [ContentController::class, 'show'])->whereUuid('item')->name('website.content.show');
        Route::put('/{item}', [ContentController::class, 'update'])->whereUuid('item')->name('website.content.update');
        Route::delete('/{item}', [ContentController::class, 'destroy'])->whereUuid('item')->middleware('right:website.volledig')->name('website.content.destroy');
    });
    Route::get('/images', [ImagesController::class, 'index'])->name('website.images.index');
    Route::post('/images', [ImagesController::class, 'store'])->middleware('throttle:60,10')->name('website.images.store');

    Route::prefix('builder/{page}')->whereUuid('page')->group(function (): void {
        Route::get('/', [BuilderController::class, 'show'])->name('website.builder.show');
        Route::get('/state', [BuilderController::class, 'current'])->name('website.builder.state');
        Route::put('/', [BuilderController::class, 'save'])->name('website.builder.save');
        Route::post('/{action}', [BuilderController::class, 'act'])->whereIn('action', ['publish', 'revert', 'off'])->middleware('right:website.publiceren')->name('website.builder.act');
        Route::post('/discard', [BuilderController::class, 'act'])->defaults('action', 'discard')->name('website.builder.discard');
    });
});
