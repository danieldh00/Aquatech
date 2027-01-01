<?php

use App\Domains\Website\Admin\ContentKind;
use App\Domains\Website\Admin\Http\ContentController;
use App\Domains\Website\Archive\WebsiteArchiveController;
use App\Domains\Website\Builder\Http\BuilderController;
use App\Domains\Website\Clarity\ClarityFiguresController;
use App\Domains\Website\Images\ImagesController;
use App\Domains\Website\Images\PhotosController;
use App\Domains\Website\Locations\DraftsController;
use App\Domains\Website\Locations\PlacesController;
use App\Domains\Website\SearchConsole\GoogleFiguresController;
use App\Domains\Website\SearchConsole\SearchesController;
use App\Domains\Website\Seo\SeoController;
use App\Domains\Website\Settings\ConnectionsController;
use App\Domains\Website\Settings\SettingsController;
use App\Domains\Website\Settings\SettingsForms;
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
    Route::get('/photos', [PhotosController::class, 'index'])->name('website.photos.index');
    Route::put('/photos/alt', [PhotosController::class, 'describe'])->name('website.photos.describe');
    Route::post('/photos/lighter', [PhotosController::class, 'lighten'])->name('website.photos.lighten');
    Route::post('/photos/original', [PhotosController::class, 'putBack'])->name('website.photos.original');

    // Many location pages from one example; they start as drafts.
    Route::get('/places', [PlacesController::class, 'index'])->name('website.places.index');
    Route::post('/places/check', [PlacesController::class, 'check'])->name('website.places.check');
    Route::post('/places/preview', [PlacesController::class, 'preview'])->name('website.places.preview');
    Route::post('/places', [PlacesController::class, 'store'])->middleware('throttle:10,1,website-places')->name('website.places.store');
    Route::get('/drafts', [DraftsController::class, 'index'])->name('website.drafts.index');
    Route::post('/drafts/publish', [DraftsController::class, 'publish'])->middleware(['right:website.publiceren', 'throttle:20,1,website-drafts'])->name('website.drafts.publish');
    Route::post('/drafts/discard', [DraftsController::class, 'discard'])->name('website.drafts.discard');

    Route::get('/archive', [WebsiteArchiveController::class, 'index'])->name('website.archive.index');
    Route::post('/archive/restore', [WebsiteArchiveController::class, 'restore'])->name('website.archive.restore');
    Route::post('/archive/delete', [WebsiteArchiveController::class, 'destroy'])->middleware(['right:website.volledig', 'throttle:5,1,website-archive-delete'])->name('website.archive.destroy');

    Route::get('/seo', [SeoController::class, 'index'])->name('website.seo.index');
    Route::post('/seo/sitemap/{page}', [SeoController::class, 'choose'])->whereUuid('page')->name('website.seo.choose');
    // A proposal costs money and keeps a worker busy.
    Route::post('/seo/suggest/{kind}/{item}', [SeoController::class, 'suggest'])->whereIn('kind', ['paginas', 'diensten', 'projecten'])->whereUuid('item')->middleware('throttle:20,1,website-ai')->name('website.seo.suggest');
    Route::post('/seo/alt/{kind}/{item}', [SeoController::class, 'alt'])->whereIn('kind', ['paginas', 'diensten', 'projecten'])->whereUuid('item')->middleware('throttle:20,1,website-ai')->name('website.seo.alt');

    Route::get('/settings', [SettingsController::class, 'index'])->name('website.settings.index');
    Route::middleware('throttle:20,1,website-settings')->group(function (): void {
        Route::put('/settings/{part}', [SettingsController::class, 'update'])->whereIn('part', SettingsForms::PARTS)->name('website.settings.update');
        Route::put('/settings/turnstile', [SettingsController::class, 'saveTurnstile'])->name('website.settings.turnstile');
        Route::delete('/settings/turnstile', [SettingsController::class, 'removeTurnstile'])->name('website.settings.turnstile-off');
    });

    // The connections that give the figures of Websitecijfers.
    Route::get('/connections', [ConnectionsController::class, 'index'])->name('website.connections.index');
    Route::middleware('throttle:20,1,website-settings')->group(function (): void {
        Route::put('/connections/google', [ConnectionsController::class, 'saveGoogle'])->name('website.connections.google-key');
        Route::post('/connections/google', [ConnectionsController::class, 'connectGoogle'])->name('website.connections.google');
        Route::delete('/connections/google', [ConnectionsController::class, 'removeGoogle'])->name('website.connections.google-off');
        Route::put('/connections/clarity', [ConnectionsController::class, 'saveClarity'])->name('website.connections.clarity');
        Route::delete('/connections/clarity', [ConnectionsController::class, 'removeClarity'])->name('website.connections.clarity-off');
    });
    Route::get('/searches/{kind}/{item}', [SearchesController::class, 'show'])->whereIn('kind', ['paginas', 'diensten', 'projecten'])->whereUuid('item')->name('website.searches.show');
    Route::post('/searches/{kind}/{item}/suggest', [SearchesController::class, 'suggest'])->whereIn('kind', ['paginas', 'diensten', 'projecten'])->whereUuid('item')->middleware('throttle:20,1,website-ai')->name('website.searches.suggest');

    Route::prefix('builder/{page}')->whereUuid('page')->group(function (): void {
        Route::get('/', [BuilderController::class, 'show'])->name('website.builder.show');
        Route::get('/state', [BuilderController::class, 'current'])->name('website.builder.state');
        Route::put('/', [BuilderController::class, 'save'])->name('website.builder.save');
        Route::post('/{action}', [BuilderController::class, 'act'])->whereIn('action', ['publish', 'revert', 'off'])->middleware('right:website.publiceren')->name('website.builder.act');
        Route::post('/discard', [BuilderController::class, 'act'])->defaults('action', 'discard')->name('website.builder.discard');
    });
});

// Part of Websitecijfers, next to the visits in SiteFigures.
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:rapportages.inzien'])->prefix('website/figures')->group(function (): void {
    Route::get('/google', [GoogleFiguresController::class, 'show'])->name('website.figures.google');
    Route::post('/google/index', [GoogleFiguresController::class, 'index'])->name('website.figures.google-index');
    Route::get('/clarity', ClarityFiguresController::class)->name('website.figures.clarity');
});
