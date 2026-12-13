<?php

use App\Domains\Purchasing\Http\ApplyPriceListController;
use App\Domains\Purchasing\Http\ApproveProposalsController;
use App\Domains\Purchasing\Http\CancelOrderController;
use App\Domains\Purchasing\Http\CloseOrderController;
use App\Domains\Purchasing\Http\DeleteOrderController;
use App\Domains\Purchasing\Http\DismissProposalController;
use App\Domains\Purchasing\Http\ListOrdersController;
use App\Domains\Purchasing\Http\ListProposalsController;
use App\Domains\Purchasing\Http\PlaceOrderController;
use App\Domains\Purchasing\Http\PreviewPriceListController;
use App\Domains\Purchasing\Http\PriceListFieldsController;
use App\Domains\Purchasing\Http\ReadOrderDocumentController;
use App\Domains\Purchasing\Http\ReceiveOrderController;
use App\Domains\Purchasing\Http\RefreshProposalsController;
use App\Domains\Purchasing\Http\RestoreProposalsController;
use App\Domains\Purchasing\Http\ShowOrderController;
use App\Domains\Purchasing\Http\ShowOrderDocumentController;
use App\Domains\Purchasing\Http\ShowProposalController;
use App\Domains\Purchasing\Http\StoreOrderController;
use App\Domains\Purchasing\Http\StoreOrderDocumentController;
use App\Domains\Purchasing\Http\StoreOrderFreightInvoiceController;
use App\Domains\Purchasing\Http\StoreReceivedOrderController;
use App\Domains\Purchasing\Http\UpdateOrderController;
use Illuminate\Support\Facades\Route;

/*
 * Purchasing (ADR 0035): purchase orders, receipts, the purchase proposal with automatic proposals and supplier price
 * lists. Everything needs the right `voorraad`, as in the old application.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,purchasing', 'right:voorraad'])->prefix('purchasing')->group(function (): void {
    Route::get('/orders', ListOrdersController::class)->name('purchasing.orders.index');
    Route::post('/orders', StoreOrderController::class)->name('purchasing.orders.store');
    Route::post('/orders/received', StoreReceivedOrderController::class)->name('purchasing.orders.store-received');
    Route::get('/orders/{order}', ShowOrderController::class)->whereUuid('order')->name('purchasing.orders.show');
    Route::put('/orders/{order}', UpdateOrderController::class)->whereUuid('order')->name('purchasing.orders.update');
    Route::delete('/orders/{order}', DeleteOrderController::class)->whereUuid('order')->name('purchasing.orders.destroy');
    Route::get('/orders/{order}/document', ShowOrderDocumentController::class)->whereUuid('order')->name('purchasing.orders.document.show');
    Route::post('/orders/{order}/document', StoreOrderDocumentController::class)->whereUuid('order')->name('purchasing.orders.document.store');
    Route::post('/orders/{order}/place', PlaceOrderController::class)->whereUuid('order')->name('purchasing.orders.place');
    Route::post('/orders/{order}/receive', ReceiveOrderController::class)->whereUuid('order')->name('purchasing.orders.receive');
    Route::post('/orders/{order}/close', CloseOrderController::class)->whereUuid('order')->name('purchasing.orders.close');
    Route::post('/orders/{order}/cancel', CancelOrderController::class)->whereUuid('order')->name('purchasing.orders.cancel');

    Route::get('/proposal', ShowProposalController::class)->name('purchasing.proposal');
    Route::get('/proposals', ListProposalsController::class)->name('purchasing.proposals.index');
    Route::post('/proposals/approve', ApproveProposalsController::class)->name('purchasing.proposals.approve');
    Route::post('/proposals/restore', RestoreProposalsController::class)->name('purchasing.proposals.restore');
    Route::post('/proposals/{order}/dismiss', DismissProposalController::class)->whereUuid('order')->name('purchasing.proposals.dismiss');

    Route::get('/price-lists/fields', PriceListFieldsController::class)->name('purchasing.price-lists.fields');
});

// Heavier: a whole proposal round or a price list of up to 5000 rows.
Route::middleware(['auth:sanctum', 'throttle:10,1,purchasing-heavy', 'right:voorraad'])->prefix('purchasing')->group(function (): void {
    Route::post('/documents/read', ReadOrderDocumentController::class)->name('purchasing.documents.read');
    Route::post('/proposals/refresh', RefreshProposalsController::class)->name('purchasing.proposals.refresh');
    Route::post('/price-lists/{supplier}/preview', PreviewPriceListController::class)->whereUuid('supplier')->name('purchasing.price-lists.preview');
    Route::post('/price-lists/{supplier}/apply', ApplyPriceListController::class)->whereUuid('supplier')->name('purchasing.price-lists.apply');
});

// A freight invoice on what an order received (ADR 0120): 30 per minute, as booking one on the Vracht screen.
Route::middleware(['auth:sanctum', 'throttle:30,1,stock-freight', 'right:voorraad'])->prefix('purchasing')->group(function (): void {
    Route::post('/orders/{order}/freight-invoices', StoreOrderFreightInvoiceController::class)->whereUuid('order')->name('purchasing.orders.freight-invoices.store');
});
