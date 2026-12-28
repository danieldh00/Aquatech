<?php

use App\Domains\Webshop\Http\Content\PickShopProductsController;
use App\Domains\Webshop\Http\Content\PlacePagesController;
use App\Domains\Webshop\Http\Content\PreviewShopContentController;
use App\Domains\Webshop\Http\Content\ShopContentController;
use App\Domains\Webshop\Http\Content\ShopContentImagesController;
use App\Domains\Webshop\Http\Insights\ExportFunnelController;
use App\Domains\Webshop\Http\Insights\ExportSearchMissesController;
use App\Domains\Webshop\Http\Insights\ListSearchMissesController;
use App\Domains\Webshop\Http\Insights\ShowFunnelController;
use App\Domains\Webshop\Http\KeywordListsController;
use App\Domains\Webshop\Http\Orders\CancelOrderController;
use App\Domains\Webshop\Http\Orders\ChangeOrderController;
use App\Domains\Webshop\Http\Orders\DropRemainderController;
use App\Domains\Webshop\Http\Orders\ExportOrdersController;
use App\Domains\Webshop\Http\Orders\ListOrdersController;
use App\Domains\Webshop\Http\Orders\OrderDraftsController;
use App\Domains\Webshop\Http\Orders\OrderEntryLookupController;
use App\Domains\Webshop\Http\Orders\PaymentWebhookController;
use App\Domains\Webshop\Http\Orders\PreviewOrderChangeController;
use App\Domains\Webshop\Http\Orders\PriceManualOrderController;
use App\Domains\Webshop\Http\Orders\RecheckOrderVatController;
use App\Domains\Webshop\Http\Orders\ReorderController;
use App\Domains\Webshop\Http\Orders\ResendConfirmationController;
use App\Domains\Webshop\Http\Orders\ShowOrderController;
use App\Domains\Webshop\Http\Orders\StoreManualOrderController;
use App\Domains\Webshop\Http\Orders\UpdateOrderCustomerEditController;
use App\Domains\Webshop\Http\Orders\UpdateOrderDetailsController;
use App\Domains\Webshop\Http\Orders\UpdateOrderPartialController;
use App\Domains\Webshop\Http\ShowArticleTermsController;
use App\Domains\Webshop\Http\ShowDeliveryRulesController;
use App\Domains\Webshop\Http\ShowMeasurementController;
use App\Domains\Webshop\Http\ShowPaymentOptionsController;
use App\Domains\Webshop\Http\ShowSeoController;
use App\Domains\Webshop\Http\ShowShippingController;
use App\Domains\Webshop\Http\SuggestSeoController;
use App\Domains\Webshop\Http\UpdateArticleTermsController;
use App\Domains\Webshop\Http\UpdateDeliveryRulesController;
use App\Domains\Webshop\Http\UpdateMeasurementController;
use App\Domains\Webshop\Http\UpdatePaymentOptionsController;
use App\Domains\Webshop\Http\UpdateSeoController;
use App\Domains\Webshop\Http\UpdateShippingController;
use App\Domains\Webshop\Report\ExportReportController;
use App\Domains\Webshop\Report\ShowReportController;
use Illuminate\Support\Facades\Route;

/*
 * Webshop (ADR 0045, token API superseded by ADR 0156):
 * - /api/public/webshop/*: the webhook of the payment provider (no session, no token, throttled; ADR 0046);
 * - /api/webshop/*: the app. each group has the right of its domain (ADR 0168): settings `instellingen`, orders `verkooporders`,
 *   reports `rapportages`, content and SEO `webshop`, the terms of an article `artikelen`.
 * The old token API /api/shop/* (bearer shp_…, only used by the Node storefront) is gone (Melding: TAK-0304): the Vue
 * storefront runs the account, order and content controllers in this process (Storefront/Forms, ShopAccountApi).
 */
Route::middleware(['throttle:60,1'])->prefix('public/webshop')->group(function (): void {
    Route::post('/payments/{order}', PaymentWebhookController::class)->whereUuid('order')->name('webshop.payments.webhook');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:instellingen'])->prefix('webshop')->group(function (): void {
    Route::get('/delivery-rules', ShowDeliveryRulesController::class)->name('webshop.delivery-rules.show');
    Route::put('/delivery-rules', UpdateDeliveryRulesController::class)->name('webshop.delivery-rules.update');
    Route::get('/shipping', ShowShippingController::class)->name('webshop.shipping.show');
    Route::put('/shipping', UpdateShippingController::class)->name('webshop.shipping.update');
    Route::get('/payment', ShowPaymentOptionsController::class)->name('webshop.payment.show');
    Route::put('/payment', UpdatePaymentOptionsController::class)->name('webshop.payment.update');
    Route::get('/measurement', ShowMeasurementController::class)->name('webshop.measurement.show');
    Route::put('/measurement', UpdateMeasurementController::class)->name('webshop.measurement.update');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:webshop'])->prefix('webshop')->group(function (): void {
    Route::get('/seo', ShowSeoController::class)->name('webshop.seo.show');
    Route::put('/seo', UpdateSeoController::class)->name('webshop.seo.update');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:verkooporders'])->prefix('webshop')->group(function (): void {
    Route::get('/orders', ListOrdersController::class)->name('webshop.orders.index');
    Route::get('/orders.xlsx', ExportOrdersController::class)->name('webshop.orders.export');
    Route::get('/orders/{order}', ShowOrderController::class)->whereUuid('order')->name('webshop.orders.show');
    Route::post('/orders/{order}/changes', ChangeOrderController::class)->whereUuid('order')->middleware('throttle:60,1')->name('webshop.orders.changes');
    Route::put('/orders/{order}/details', UpdateOrderDetailsController::class)->whereUuid('order')->name('webshop.orders.details');
    Route::post('/orders/{order}/confirmation', ResendConfirmationController::class)->whereUuid('order')->middleware('throttle:6,1,order-confirmation')->name('webshop.orders.confirmation');
    Route::post('/orders/{order}/cancel', CancelOrderController::class)->whereUuid('order')->middleware('right:verkooporders.volledig')->name('webshop.orders.cancel');
    Route::post('/orders/{order}/drop-rest', DropRemainderController::class)->whereUuid('order')->middleware(['right:verkooporders.volledig', 'throttle:30,1'])->name('webshop.orders.drop-rest');
    Route::post('/orders/{order}/vat-check', RecheckOrderVatController::class)->whereUuid('order')->middleware('throttle:20,1')->name('webshop.orders.vat-check');
    Route::put('/orders/{order}/customer-edit', UpdateOrderCustomerEditController::class)->whereUuid('order')->middleware('throttle:60,1')->name('webshop.orders.customer-edit');
    Route::put('/orders/{order}/allow-partial', UpdateOrderPartialController::class)->whereUuid('order')->name('webshop.orders.allow-partial');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:rapportages'])->prefix('webshop')->group(function (): void {
    Route::get('/search-misses', ListSearchMissesController::class)->name('webshop.search-misses.index');
    Route::get('/search-misses.xlsx', ExportSearchMissesController::class)->name('webshop.search-misses.export');
    Route::get('/funnel', ShowFunnelController::class)->name('webshop.funnel.show');
    Route::get('/funnel.xlsx', ExportFunnelController::class)->name('webshop.funnel.export');
    Route::get('/report', ShowReportController::class)->middleware('right:gegevens.projectbedragen')->name('webshop.report.show');
    Route::get('/report.xlsx', ExportReportController::class)->middleware('right:gegevens.projectbedragen')->name('webshop.report.export');
});

// Verkoop > Bestellingen > Nieuwe bestelling (TAK-0040): an order entered by hand. The price preview and the searches are
// called while typing, so this group has a roomier limit than the rest of the order screens.
Route::middleware(['auth:sanctum', 'throttle:240,1', 'right:verkooporders'])->prefix('webshop')->group(function (): void {
    Route::get('/order-entry/customers', [OrderEntryLookupController::class, 'customers'])->name('webshop.order-entry.customers');
    Route::get('/order-entry/articles', [OrderEntryLookupController::class, 'articles'])->name('webshop.order-entry.articles');
    Route::post('/order-entry/price', PriceManualOrderController::class)->name('webshop.order-entry.price');
    Route::post('/orders/{order}/changes/preview', PreviewOrderChangeController::class)->whereUuid('order')->name('webshop.orders.changes-preview');
    Route::get('/order-entry/from-order/{order}', ReorderController::class)->whereUuid('order')->middleware('right:verkooporders.bewerken')->name('webshop.order-entry.from-order');
    Route::post('/manual-orders', StoreManualOrderController::class)->name('webshop.manual-orders.store');
    Route::get('/order-drafts', [OrderDraftsController::class, 'index'])->name('webshop.order-drafts.index');
    Route::post('/order-drafts', [OrderDraftsController::class, 'store'])->name('webshop.order-drafts.store');
    Route::get('/order-drafts/{draft}', [OrderDraftsController::class, 'show'])->whereUuid('draft')->name('webshop.order-drafts.show');
    Route::put('/order-drafts/{draft}', [OrderDraftsController::class, 'update'])->whereUuid('draft')->name('webshop.order-drafts.update');
    Route::delete('/order-drafts/{draft}', [OrderDraftsController::class, 'destroy'])->whereUuid('draft')->name('webshop.order-drafts.destroy');
});

// Beheer > Webshop-inhoud (ADR 0138, 0177): site data, start page, menu tree, pages and pictures, with draft and publish. A slug is checked
// by ContentSanitizer (pages) or here (parts and actions).
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:webshop'])->prefix('webshop/content')->group(function (): void {
    Route::get('/', [ShopContentController::class, 'show'])->name('webshop.content.show');
    Route::put('/site', [ShopContentController::class, 'saveSite'])->name('webshop.content.site');
    Route::put('/home', [ShopContentController::class, 'saveHome'])->name('webshop.content.home');
    Route::put('/menu', [ShopContentController::class, 'saveMenu'])->name('webshop.content.menu');
    Route::post('/{part}/{action}', [ShopContentController::class, 'act'])->whereIn('part', ['site', 'home', 'menu'])->whereIn('action', ['publish', 'discard', 'revert'])->middleware('right:webshop.publiceren')->name('webshop.content.act');
    Route::post('/places', [PlacePagesController::class, 'store'])->name('webshop.content.places.store');
    Route::post('/places/publish', [PlacePagesController::class, 'publish'])->middleware('right:webshop.publiceren')->name('webshop.content.places.publish');
    Route::put('/pages/{slug}', [ShopContentController::class, 'savePage'])->where('slug', '[A-Za-z0-9-]{1,80}')->name('webshop.content.pages.save');
    Route::post('/pages/{slug}/{action}', [ShopContentController::class, 'actOnPage'])->where('slug', '[A-Za-z0-9-]{1,80}')->whereIn('action', ['publish', 'discard', 'revert'])->middleware('right:webshop.publiceren')->name('webshop.content.pages.act');
    Route::delete('/pages/{slug}', [ShopContentController::class, 'removePage'])->where('slug', '[A-Za-z0-9-]{1,80}')->middleware('right:webshop.volledig')->name('webshop.content.pages.destroy');
    Route::get('/images/{image}', [ShopContentImagesController::class, 'show'])->whereUuid('image')->name('webshop.content.images.show');
    Route::delete('/images/{image}', [ShopContentImagesController::class, 'destroy'])->whereUuid('image')->middleware('right:webshop.volledig')->name('webshop.content.images.destroy');
});

// The page editor draws the page again after every pause in typing and looks up articles while someone searches: a limit of
// its own, so that never eats up the room for saving (Melding: TAK-0457).
Route::middleware(['auth:sanctum', 'throttle:240,1,webshop-content-editor', 'right:webshop'])->prefix('webshop/content')->group(function (): void {
    Route::post('/preview', PreviewShopContentController::class)->name('webshop.content.preview');
    Route::get('/products', PickShopProductsController::class)->name('webshop.content.products');
});

// Uploading a picture is heavier: at most 30 a minute per user.
Route::middleware(['auth:sanctum', 'throttle:30,1', 'right:webshop'])->prefix('webshop/content')->group(function (): void {
    Route::post('/images', [ShopContentImagesController::class, 'store'])->name('webshop.content.images.store');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:artikelen'])->prefix('webshop')->group(function (): void {
    Route::get('/articles/{article}/terms', ShowArticleTermsController::class)->whereUuid('article')->name('webshop.article-terms.show');
    Route::put('/articles/{article}/terms', UpdateArticleTermsController::class)->whereUuid('article')->name('webshop.article-terms.update');
    Route::post('/articles/{article}/seo-suggestion', SuggestSeoController::class)->middleware('throttle:20,1,webshop-seo-suggestion')->whereUuid('article')->name('webshop.article-seo-suggestion');
    Route::get('/keyword-lists', [KeywordListsController::class, 'preview'])->name('webshop.keyword-lists.preview');
    Route::post('/keyword-lists', [KeywordListsController::class, 'apply'])->name('webshop.keyword-lists.apply');
});
