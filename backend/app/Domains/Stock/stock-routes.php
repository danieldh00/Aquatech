<?php

use App\Domains\Stock\Files\Http\StockFilesController;
use App\Domains\Stock\Files\StockFiles;
use App\Domains\Stock\Freight\Http\ListFreightInvoicesController;
use App\Domains\Stock\Freight\Http\ListFreightLayersController;
use App\Domains\Stock\Freight\Http\PreviewFreightInvoiceController;
use App\Domains\Stock\Freight\Http\ShowFreightInvoiceController;
use App\Domains\Stock\Freight\Http\ShowFreightRuleController;
use App\Domains\Stock\Freight\Http\ShowFreightSettingsController;
use App\Domains\Stock\Freight\Http\StoreFreightInvoiceController;
use App\Domains\Stock\Freight\Http\UpdateFreightRuleController;
use App\Domains\Stock\Freight\Http\UpdateFreightSettingsController;
use App\Domains\Stock\Http\BulkBookController;
use App\Domains\Stock\Http\CountImportController;
use App\Domains\Stock\Http\ExportBookSheetController;
use App\Domains\Stock\Http\ExportCountSheetController;
use App\Domains\Stock\Http\ExportMovementsController;
use App\Domains\Stock\Http\ExportStockController;
use App\Domains\Stock\Http\ListBookLinesController;
use App\Domains\Stock\Http\ListMovementsController;
use App\Domains\Stock\Http\ListReservationsController;
use App\Domains\Stock\Http\ListStockController;
use App\Domains\Stock\Http\ShowStockArticleController;
use App\Domains\Stock\Http\StoreAssemblyController;
use App\Domains\Stock\Http\StoreMovementController;
use App\Domains\Stock\Http\UpdateLayerCostController;
use App\Domains\Stock\Http\UpdateStockSettingsController;
use App\Domains\Stock\Http\WarehouseLocationsController;
use Illuminate\Support\Facades\Route;

/*
 * Stock (ADR 0030): stock per article, minimum and location, movements by hand (receipt, correction, count), the
 * movement log, reservations and the count from Excel. Everything needs the right `voorraad`, as in the old application.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,stock', 'right:voorraad'])->prefix('stock')->group(function (): void {
    Route::get('/', ListStockController::class)->name('stock.index');
    Route::get('/export', ExportStockController::class)->name('stock.export');
    Route::get('/movements', ListMovementsController::class)->name('stock.movements.index');
    Route::get('/movements/export', ExportMovementsController::class)->name('stock.movements.export');
    Route::get('/count-sheet', ExportCountSheetController::class)->name('stock.count-sheet');
    // POST for a large selection: 500 article ids do not fit in an address.
    Route::match(['get', 'post'], '/book-lines', ListBookLinesController::class)->name('stock.book-lines');
    Route::match(['get', 'post'], '/book-sheet', ExportBookSheetController::class)->name('stock.book-sheet');
    Route::get('/reservations', ListReservationsController::class)->name('stock.reservations.index');
    Route::get('/articles/{article}', ShowStockArticleController::class)->whereUuid('article')->name('stock.articles.show');
    Route::put('/articles/{article}/settings', UpdateStockSettingsController::class)->whereUuid('article')->name('stock.articles.settings');
    Route::put('/articles/{article}/layers/{layer}', UpdateLayerCostController::class)->whereUuid(['article', 'layer'])->middleware('right:gegevens.inkoopprijzen')->name('stock.articles.layers.cost');
    Route::post('/articles/{article}/movements', StoreMovementController::class)->whereUuid('article')->name('stock.articles.movements.store');
    Route::post('/articles/{article}/assemblies', StoreAssemblyController::class)->whereUuid('article')->name('stock.articles.assemblies.store');
});

// A count from Excel books many articles at once: a tight limit per user, as in the old application (30 per hour).
Route::middleware(['auth:sanctum', 'throttle:30,60,stock-count-import', 'right:voorraad'])->prefix('stock')->group(function (): void {
    Route::post('/count-import', CountImportController::class)->middleware('right:voorraad.correctie')->name('stock.count-import');
});

// Many articles at once, check and book, for example the starting stock per category: 120 per hour per user.
Route::middleware(['auth:sanctum', 'throttle:120,60,stock-bulk-book', 'right:voorraad'])->prefix('stock')->group(function (): void {
    Route::post('/bulk-book', BulkBookController::class)->name('stock.bulk-book');
});

/*
 * Freight in the cost price (ADR 0120): the setting (saving it needs `beheer`), the rules per article and category,
 * and freight invoices on receipts. Reading and booking need `voorraad`, as in the old application.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,stock', 'right:voorraad'])->prefix('stock')->group(function (): void {
    Route::get('/freight/settings', ShowFreightSettingsController::class)->middleware('right:gegevens.inkoopprijzen')->name('stock.freight.settings.show');
    Route::put('/freight/settings', UpdateFreightSettingsController::class)->middleware('right:voorraad.volledig')->middleware(['right:instellingen', 'right:gegevens.inkoopprijzen'])->name('stock.freight.settings.update');
    Route::get('/freight/layers', ListFreightLayersController::class)->middleware('right:gegevens.inkoopprijzen')->name('stock.freight.layers.index');
    Route::get('/freight/invoices', ListFreightInvoicesController::class)->middleware('right:gegevens.inkoopprijzen')->name('stock.freight.invoices.index');
    Route::get('/freight/invoices/{invoice}', ShowFreightInvoiceController::class)->whereUuid('invoice')->middleware('right:gegevens.inkoopprijzen')->name('stock.freight.invoices.show');
    Route::get('/articles/{subject}/freight', ShowFreightRuleController::class)->whereUuid('subject')->middleware('right:gegevens.inkoopprijzen')->name('stock.articles.freight.show');
    Route::put('/articles/{subject}/freight', UpdateFreightRuleController::class)->whereUuid('subject')->middleware('right:gegevens.inkoopprijzen')->name('stock.articles.freight.update');
    Route::get('/categories/{subject}/freight', ShowFreightRuleController::class)->whereUuid('subject')->middleware('right:gegevens.inkoopprijzen')->name('stock.categories.freight.show');
    Route::put('/categories/{subject}/freight', UpdateFreightRuleController::class)->whereUuid('subject')->middleware('right:gegevens.inkoopprijzen')->name('stock.categories.freight.update');
});

// Spreading and booking a freight invoice: 30 per minute per user, as in the old application.
Route::middleware(['auth:sanctum', 'throttle:30,1,stock-freight', 'right:voorraad'])->prefix('stock')->group(function (): void {
    Route::post('/freight/preview', PreviewFreightInvoiceController::class)->middleware('right:gegevens.inkoopprijzen')->name('stock.freight.preview');
    Route::post('/freight/invoices', StoreFreightInvoiceController::class)->middleware('right:gegevens.inkoopprijzen')->name('stock.freight.invoices.store');
});

/*
 * Files with a receipt, purchase order or freight invoice (Melding: TAK-0677): only for whoever sees purchase prices. Adding
 * one has its own limit, because every file is up to 10 MB.
 */
Route::middleware(['auth:sanctum', 'right:voorraad', 'right:gegevens.inkoopprijzen'])->prefix('stock/files')->group(function (): void {
    Route::get('/{file}', [StockFilesController::class, 'show'])->whereUuid('file')->middleware('throttle:120,1,stock')->name('stock.files.show');
    Route::delete('/{file}', [StockFilesController::class, 'destroy'])->whereUuid('file')->middleware(['throttle:120,1,stock', 'right:voorraad.volledig'])->name('stock.files.destroy');
    // The id of a booking is its batch key, which need not be a uuid.
    Route::get('/{owner}/{id}', [StockFilesController::class, 'index'])->whereIn('owner', StockFiles::OWNERS)->where('id', '[A-Za-z0-9-]{8,64}')->middleware('throttle:120,1,stock')->name('stock.files.index');
    Route::post('/{owner}/{id}', [StockFilesController::class, 'store'])->whereIn('owner', StockFiles::OWNERS)->where('id', '[A-Za-z0-9-]{8,64}')->middleware('throttle:60,10,stock-files')->name('stock.files.store');
});

/*
 * Warehouse locations in walking-route order (Melding: TAK-0049): everyone with `voorraad` reads, only `beheer` changes.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,stock', 'right:voorraad'])->prefix('stock/locations')->group(function (): void {
    Route::get('/', [WarehouseLocationsController::class, 'index'])->withoutMiddleware('right:voorraad')->middleware('right:voorraad|artikelen|magazijn')->name('stock.locations.index');
    Route::middleware('right:voorraad.volledig')->group(function (): void {
        Route::post('/', [WarehouseLocationsController::class, 'store'])->name('stock.locations.store');
        Route::put('/order', [WarehouseLocationsController::class, 'reorder'])->name('stock.locations.reorder');
        Route::put('/{location}', [WarehouseLocationsController::class, 'update'])->whereUuid('location')->name('stock.locations.update');
        Route::delete('/{location}', [WarehouseLocationsController::class, 'destroy'])->whereUuid('location')->name('stock.locations.destroy');
    });
});
