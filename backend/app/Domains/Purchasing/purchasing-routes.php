<?php

use App\Domains\Purchasing\Http\ApplyOrderInvoiceController;
use App\Domains\Purchasing\Http\ApplyPriceListController;
use App\Domains\Purchasing\Http\ApproveProposalsController;
use App\Domains\Purchasing\Http\CancelOrderController;
use App\Domains\Purchasing\Http\CloseOrderController;
use App\Domains\Purchasing\Http\DeleteOrderController;
use App\Domains\Purchasing\Http\DeliverOrderController;
use App\Domains\Purchasing\Http\DirectReceiptController;
use App\Domains\Purchasing\Http\DismissProposalController;
use App\Domains\Purchasing\Http\ExportOrdersController;
use App\Domains\Purchasing\Http\ExportProposalController;
use App\Domains\Purchasing\Http\GenerateCustomerOrdersController;
use App\Domains\Purchasing\Http\ListCustomerOrdersController;
use App\Domains\Purchasing\Http\ListOrderQuantitiesController;
use App\Domains\Purchasing\Http\ListOrdersController;
use App\Domains\Purchasing\Http\ListProposalsController;
use App\Domains\Purchasing\Http\ListReceiptsController;
use App\Domains\Purchasing\Http\ListSupplierPacksController;
use App\Domains\Purchasing\Http\LookupReceiptController;
use App\Domains\Purchasing\Http\OrderExcelController;
use App\Domains\Purchasing\Http\OrderPdfController;
use App\Domains\Purchasing\Http\OrderPhotosController;
use App\Domains\Purchasing\Http\PlaceOrderController;
use App\Domains\Purchasing\Http\PreviewPriceListController;
use App\Domains\Purchasing\Http\PriceListFieldsController;
use App\Domains\Purchasing\Http\ReachOrderMilestoneController;
use App\Domains\Purchasing\Http\ReadFreightInvoiceController;
use App\Domains\Purchasing\Http\ReadOrderDocumentController;
use App\Domains\Purchasing\Http\ReadOrderInvoiceController;
use App\Domains\Purchasing\Http\ReceiveOrderController;
use App\Domains\Purchasing\Http\ReceiveReceiptController;
use App\Domains\Purchasing\Http\RecognizeConversationController;
use App\Domains\Purchasing\Http\RefreshProposalsController;
use App\Domains\Purchasing\Http\RestoreProposalsController;
use App\Domains\Purchasing\Http\SendOrderController;
use App\Domains\Purchasing\Http\ShowArticleIncomingController;
use App\Domains\Purchasing\Http\ShowAttentionController;
use App\Domains\Purchasing\Http\ShowOrderController;
use App\Domains\Purchasing\Http\ShowOrderDocumentController;
use App\Domains\Purchasing\Http\ShowOrderMailController;
use App\Domains\Purchasing\Http\ShowOrderTimelineController;
use App\Domains\Purchasing\Http\ShowProposalController;
use App\Domains\Purchasing\Http\ShowReceiptController;
use App\Domains\Purchasing\Http\ShowSupplierLogbookController;
use App\Domains\Purchasing\Http\StoreConversationController;
use App\Domains\Purchasing\Http\StoreOrderController;
use App\Domains\Purchasing\Http\StoreOrderDocumentController;
use App\Domains\Purchasing\Http\StoreOrderFreightInvoiceController;
use App\Domains\Purchasing\Http\StoreReceivedOrderController;
use App\Domains\Purchasing\Http\UpdateOrderController;
use App\Domains\Purchasing\Http\UpdateOrderDatesController;
use App\Domains\Purchasing\Http\UpdateOrderDeliveryController;
use Illuminate\Support\Facades\Route;

/*
 * Purchasing (ADR 0035): purchase orders, receipts, the purchase proposal with automatic proposals and supplier price
 * lists. Everything follows the domain `inkoop`.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,purchasing', 'right:inkoop'])->prefix('purchasing')->group(function (): void {
    Route::get('/orders', ListOrdersController::class)->name('purchasing.orders.index');
    Route::get('/orders/export', ExportOrdersController::class)->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.export');
    Route::post('/orders', StoreOrderController::class)->name('purchasing.orders.store');
    Route::post('/orders/received', StoreReceivedOrderController::class)->name('purchasing.orders.store-received');
    Route::get('/orders/{order}', ShowOrderController::class)->whereUuid('order')->name('purchasing.orders.show');
    Route::put('/orders/{order}', UpdateOrderController::class)->whereUuid('order')->name('purchasing.orders.update');
    Route::delete('/orders/{order}', DeleteOrderController::class)->whereUuid('order')->middleware('right:inkoop.volledig')->name('purchasing.orders.destroy');
    Route::get('/orders/{order}/document', ShowOrderDocumentController::class)->whereUuid('order')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.document.show');
    Route::post('/orders/{order}/document', StoreOrderDocumentController::class)->whereUuid('order')->name('purchasing.orders.document.store');
    Route::post('/orders/{order}/place', PlaceOrderController::class)->whereUuid('order')->name('purchasing.orders.place');
    Route::post('/orders/{order}/receive', ReceiveOrderController::class)->whereUuid('order')->name('purchasing.orders.receive');
    Route::post('/orders/{order}/close', CloseOrderController::class)->whereUuid('order')->name('purchasing.orders.close');
    Route::post('/orders/{order}/delivered', DeliverOrderController::class)->whereUuid('order')->name('purchasing.orders.delivered');
    Route::post('/orders/{order}/cancel', CancelOrderController::class)->whereUuid('order')->name('purchasing.orders.cancel');

    Route::get('/orders/{order}/excel', OrderExcelController::class)->whereUuid('order')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.excel');
    Route::get('/orders/{order}/pdf', OrderPdfController::class)->whereUuid('order')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.pdf');
    Route::get('/orders/{order}/mail', ShowOrderMailController::class)->whereUuid('order')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.mail');
    Route::put('/orders/{order}/delivery', UpdateOrderDeliveryController::class)->whereUuid('order')->name('purchasing.orders.delivery');
    // Dates and logbook of an order and the logbook of a supplier (Melding: TAK-0036): reading needs only voorraad (the
    // pc screens show them); the status buttons and date changes of the mobile app also the right Mobiele app: inkoop.
    Route::get('/orders/{order}/timeline', ShowOrderTimelineController::class)->whereUuid('order')->name('purchasing.orders.timeline');
    Route::get('/suppliers/{supplier}/logbook', ShowSupplierLogbookController::class)->whereUuid('supplier')->name('purchasing.suppliers.logbook');
    Route::post('/orders/{order}/milestone', ReachOrderMilestoneController::class)->whereUuid('order')->middleware('right:mobiel.inkoop')->name('purchasing.orders.milestone');
    Route::put('/orders/{order}/dates', UpdateOrderDatesController::class)->whereUuid('order')->middleware('right:mobiel.inkoop')->name('purchasing.orders.dates');
    Route::post('/conversations/recognize', RecognizeConversationController::class)->middleware('right:mobiel.inkoop')->name('purchasing.conversations.recognize');
    Route::post('/conversations', StoreConversationController::class)->middleware('right:mobiel.inkoop')->name('purchasing.conversations.store');
    // Photos of the order (packing slip, CMR, damage): seen in the logbook, added from the mobile app.
    Route::get('/orders/{order}/photos', [OrderPhotosController::class, 'index'])->whereUuid('order')->name('purchasing.orders.photos.index');
    Route::get('/orders/{order}/photos/{photo}', [OrderPhotosController::class, 'show'])->whereUuid(['order', 'photo'])->name('purchasing.orders.photos.show');
    // Start screen of the mobile app: Aandacht nodig and Recent vastgelegd; the article screen: what is on the way.
    Route::get('/attention', ShowAttentionController::class)->middleware('right:mobiel.inkoop')->name('purchasing.attention');
    Route::get('/articles/{article}/incoming', ShowArticleIncomingController::class)->whereUuid('article')->middleware('right:mobiel.artikelen')->withoutMiddleware('right:inkoop')->middleware('right:inkoop|artikelen')->name('purchasing.articles.incoming');
    // Purchase packs of an article at a supplier, for adding a line by hand (Melding: TAK-0030).
    Route::get('/suppliers/{supplier}/packs', ListSupplierPacksController::class)->whereUuid('supplier')->name('purchasing.suppliers.packs');
    // "Bestellen per" of articles at a supplier, to warn about a quantity that is no full box (Melding: TAK-0672).
    Route::get('/suppliers/{supplier}/order-quantities', ListOrderQuantitiesController::class)->whereUuid('supplier')->name('purchasing.suppliers.order-quantities');
    // Prices of a later invoice on a received order (Melding: TAK-0021).
    Route::post('/orders/{order}/invoice/apply', ApplyOrderInvoiceController::class)->whereUuid('order')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.invoice.apply');

    // Purchase orders for customer orders (Melding: TAK-0022, ADR 0128).
    Route::get('/customer-orders', ListCustomerOrdersController::class)->name('purchasing.customer-orders.index');
    Route::post('/customer-orders/generate', GenerateCustomerOrdersController::class)->name('purchasing.customer-orders.generate');

    Route::get('/proposal', ShowProposalController::class)->name('purchasing.proposal');
    Route::get('/proposal/export', ExportProposalController::class)->middleware('right:gegevens.inkoopprijzen')->name('purchasing.proposal.export');
    Route::get('/proposals', ListProposalsController::class)->name('purchasing.proposals.index');
    Route::post('/proposals/approve', ApproveProposalsController::class)->name('purchasing.proposals.approve');
    Route::post('/proposals/restore', RestoreProposalsController::class)->name('purchasing.proposals.restore');
    Route::post('/proposals/{order}/dismiss', DismissProposalController::class)->whereUuid('order')->name('purchasing.proposals.dismiss');

    Route::get('/price-lists/fields', PriceListFieldsController::class)->name('purchasing.price-lists.fields');
});

// Heavier: a whole proposal round or a price list of up to 5000 rows.
Route::middleware(['auth:sanctum', 'throttle:10,1,purchasing-heavy', 'right:inkoop'])->prefix('purchasing')->group(function (): void {
    Route::post('/documents/read', ReadOrderDocumentController::class)->middleware('right:gegevens.inkoopprijzen')->name('purchasing.documents.read');
    Route::post('/orders/{order}/invoice/read', ReadOrderInvoiceController::class)->whereUuid('order')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.invoice.read');
    Route::post('/orders/{order}/freight-invoice/read', ReadFreightInvoiceController::class)->whereUuid('order')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.freight-invoice.read');
    Route::post('/proposals/refresh', RefreshProposalsController::class)->name('purchasing.proposals.refresh');
    Route::post('/price-lists/{supplier}/preview', PreviewPriceListController::class)->whereUuid('supplier')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.price-lists.preview');
    Route::post('/price-lists/{supplier}/apply', ApplyPriceListController::class)->whereUuid('supplier')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.price-lists.apply');
});

// A freight invoice on what an order received (ADR 0120): 30 per minute, as booking one on the Vracht screen.
Route::middleware(['auth:sanctum', 'throttle:30,1,stock-freight', 'right:inkoop'])->prefix('purchasing')->group(function (): void {
    Route::post('/orders/{order}/freight-invoices', StoreOrderFreightInvoiceController::class)->whereUuid('order')->middleware('right:gegevens.inkoopprijzen')->name('purchasing.orders.freight-invoices.store');
});

// A purchase order by mail to the supplier (Melding: TAK-0022): 30 per 10 minutes per user, as in the old application.
Route::middleware(['auth:sanctum', 'throttle:30,10,purchasing-mail', 'right:inkoop'])->prefix('purchasing')->group(function (): void {
    Route::post('/orders/{order}/send', SendOrderController::class)->whereUuid('order')->middleware(['right:inkoop.versturen', 'right:gegevens.inkoopprijzen'])->name('purchasing.orders.send');
});

// Goods receipt in the orderpick app (ADR 0141): right `voorraad` (Melding: TAK-0350), modules `orderpick` and `ontvangst`, answers without prices.
Route::middleware(['auth:sanctum', 'throttle:120,1,orderpick-receipts', 'right:voorraad', 'module:orderpick', 'module:ontvangst'])->prefix('orderpick/receipts')->group(function (): void {
    Route::get('/', ListReceiptsController::class)->name('orderpick.receipts.index');
    Route::get('/lookup', LookupReceiptController::class)->name('orderpick.receipts.lookup');
    // Goods without a purchase order (Melding: TAK-0093): suppliers, a scanned article and the receipt itself, no prices.
    Route::get('/direct/suppliers', [DirectReceiptController::class, 'suppliers'])->name('orderpick.receipts.direct.suppliers');
    Route::get('/direct/article', [DirectReceiptController::class, 'article'])->name('orderpick.receipts.direct.article');
    Route::post('/direct', [DirectReceiptController::class, 'store'])->name('orderpick.receipts.direct.store');
    Route::get('/{order}', ShowReceiptController::class)->whereUuid('order')->name('orderpick.receipts.show');
    Route::post('/{order}/receive', ReceiveReceiptController::class)->whereUuid('order')->name('orderpick.receipts.receive');
    // Photos of the packing slip, the CMR and damage at the receipt (Melding: TAK-0036), in the logbook of the order.
    Route::get('/{order}/photos', [OrderPhotosController::class, 'index'])->whereUuid('order')->name('orderpick.receipts.photos.index');
    Route::get('/{order}/photos/{photo}', [OrderPhotosController::class, 'show'])->whereUuid(['order', 'photo'])->name('orderpick.receipts.photos.show');
});

// Adding a photo of a purchase order (Melding: TAK-0036): up to 3 MB each, so its own limit of 20 per minute per user.
Route::middleware(['auth:sanctum', 'throttle:20,1,purchase-order-photos', 'right:inkoop', 'right:mobiel.inkoop'])->prefix('purchasing')->group(function (): void {
    Route::post('/orders/{order}/photos', [OrderPhotosController::class, 'store'])->whereUuid('order')->name('purchasing.orders.photos.store');
});
Route::middleware(['auth:sanctum', 'throttle:20,1,purchase-order-photos', 'right:voorraad', 'module:orderpick', 'module:ontvangst'])->prefix('orderpick/receipts')->group(function (): void {
    Route::post('/{order}/photos', [OrderPhotosController::class, 'store'])->whereUuid('order')->name('orderpick.receipts.photos.store');
});
