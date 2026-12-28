<?php

use App\Domains\StockCounts\Http\BlindLinesController;
use App\Domains\StockCounts\Http\BlindRecordCountController;
use App\Domains\StockCounts\Http\CancelCountController;
use App\Domains\StockCounts\Http\CloseCountController;
use App\Domains\StockCounts\Http\CountFormPdfController;
use App\Domains\StockCounts\Http\CountReportController;
use App\Domains\StockCounts\Http\CountReportXlsxController;
use App\Domains\StockCounts\Http\CountStatementPdfController;
use App\Domains\StockCounts\Http\ListCountLinesController;
use App\Domains\StockCounts\Http\ListCountLocationsController;
use App\Domains\StockCounts\Http\ListCountsController;
use App\Domains\StockCounts\Http\OpenCountController;
use App\Domains\StockCounts\Http\RecordCountController;
use App\Domains\StockCounts\Http\RecountController;
use App\Domains\StockCounts\Http\ShowCountController;
use App\Domains\StockCounts\Http\StartCountController;
use Illuminate\Support\Facades\Route;

/*
 * Stock counts (ADR 0030). Managing (start, lines with differences, recount, close, cancel) needs the right
 * `voorraad`; counting blind in the orderpick app needs `orderpick` and never sees an expected quantity or a price.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,stock-counts', 'right:magazijn|voorraad'])->prefix('stock-counts')->group(function (): void {
    Route::get('/open', OpenCountController::class)->name('stock-counts.open');
    Route::get('/{count}/blind-lines', BlindLinesController::class)->whereUuid('count')->name('stock-counts.blind-lines');
    Route::post('/{count}/blind-lines/{line}/count', BlindRecordCountController::class)->whereUuid(['count', 'line'])->name('stock-counts.blind-lines.count');
});

Route::middleware(['auth:sanctum', 'throttle:120,1,stock-counts', 'right:voorraad'])->prefix('stock-counts')->group(function (): void {
    Route::get('/', ListCountsController::class)->name('stock-counts.index');
    Route::get('/locations', ListCountLocationsController::class)->name('stock-counts.locations');
    Route::post('/', StartCountController::class)->name('stock-counts.store');
    Route::get('/{count}', ShowCountController::class)->whereUuid('count')->name('stock-counts.show');
    Route::get('/{count}/lines', ListCountLinesController::class)->whereUuid('count')->name('stock-counts.lines');
    Route::post('/{count}/lines/{line}/count', RecordCountController::class)->whereUuid(['count', 'line'])->name('stock-counts.lines.count');
    Route::get('/{count}/report', CountReportController::class)->whereUuid('count')->name('stock-counts.report');
    Route::get('/{count}/report.xlsx', CountReportXlsxController::class)->whereUuid('count')->name('stock-counts.report-xlsx');
    Route::get('/{count}/statement.pdf', CountStatementPdfController::class)->whereUuid('count')->name('stock-counts.statement');
    Route::get('/{count}/form.pdf', CountFormPdfController::class)->whereUuid('count')->name('stock-counts.form');
    Route::post('/{count}/recount', RecountController::class)->whereUuid('count')->name('stock-counts.recount');
    Route::post('/{count}/cancel', CancelCountController::class)->whereUuid('count')->name('stock-counts.cancel');
});

// Closing books every difference and asks the password again: a tight limit (5 per quarter, as in the old application).
Route::middleware(['auth:sanctum', 'throttle:5,15,stock-count-close', 'right:voorraad'])->prefix('stock-counts')->group(function (): void {
    Route::post('/{count}/close', CloseCountController::class)->whereUuid('count')->middleware('right:voorraad.correctie')->name('stock-counts.close');
});
