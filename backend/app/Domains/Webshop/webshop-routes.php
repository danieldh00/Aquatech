<?php

use App\Domains\Webshop\Http\Accounts\BusinessRequestController;
use App\Domains\Webshop\Http\Accounts\CreateGuestAccountController;
use App\Domains\Webshop\Http\Accounts\ForgotPasswordController;
use App\Domains\Webshop\Http\Accounts\ListMyBackordersController;
use App\Domains\Webshop\Http\Accounts\ListMyOrdersController;
use App\Domains\Webshop\Http\Accounts\LoginController;
use App\Domains\Webshop\Http\Accounts\LogoutController;
use App\Domains\Webshop\Http\Accounts\ProjectListController;
use App\Domains\Webshop\Http\Accounts\QuoteRequestController;
use App\Domains\Webshop\Http\Accounts\RegisterController;
use App\Domains\Webshop\Http\Accounts\RequireShopSession;
use App\Domains\Webshop\Http\Accounts\ResetPasswordController;
use App\Domains\Webshop\Http\Accounts\ShopQuoteController;
use App\Domains\Webshop\Http\Accounts\ShowAccountController;
use App\Domains\Webshop\Http\Accounts\ShowAppStaffController;
use App\Domains\Webshop\Http\Accounts\VerifyEmailController;
use App\Domains\Webshop\Http\AuthenticateShopClient;
use App\Domains\Webshop\Http\CatalogueController;
use App\Domains\Webshop\Http\Contact\ContactController;
use App\Domains\Webshop\Http\Content\ShopContentController;
use App\Domains\Webshop\Http\Content\ShopContentFeedController;
use App\Domains\Webshop\Http\Content\ShopContentImagesController;
use App\Domains\Webshop\Http\Insights\ExportFunnelController;
use App\Domains\Webshop\Http\Insights\ExportSearchMissesController;
use App\Domains\Webshop\Http\Insights\ListSearchMissesController;
use App\Domains\Webshop\Http\Insights\RecordSearchMissController;
use App\Domains\Webshop\Http\Insights\RecordShopEventController;
use App\Domains\Webshop\Http\Insights\ShowFunnelController;
use App\Domains\Webshop\Http\KeywordListsController;
use App\Domains\Webshop\Http\ListShopClientsController;
use App\Domains\Webshop\Http\Orders\CancelOrderController;
use App\Domains\Webshop\Http\Orders\ChangeMyOrderController;
use App\Domains\Webshop\Http\Orders\ChangeOrderController;
use App\Domains\Webshop\Http\Orders\DeleteOrderSlipController;
use App\Domains\Webshop\Http\Orders\ExportOrdersController;
use App\Domains\Webshop\Http\Orders\ListCustomerBackordersController;
use App\Domains\Webshop\Http\Orders\ListCustomerOrdersController;
use App\Domains\Webshop\Http\Orders\ListOrdersController;
use App\Domains\Webshop\Http\Orders\OrderDraftsController;
use App\Domains\Webshop\Http\Orders\OrderEntryLookupController;
use App\Domains\Webshop\Http\Orders\PaymentWebhookController;
use App\Domains\Webshop\Http\Orders\PlaceOrderController;
use App\Domains\Webshop\Http\Orders\PriceManualOrderController;
use App\Domains\Webshop\Http\Orders\RecheckOrderVatController;
use App\Domains\Webshop\Http\Orders\ShopOrderInvoicePdfController;
use App\Domains\Webshop\Http\Orders\ShowOrderController;
use App\Domains\Webshop\Http\Orders\ShowOrderSlipController;
use App\Domains\Webshop\Http\Orders\ShowShopOrderController;
use App\Domains\Webshop\Http\Orders\ShowShopOrderInvoiceController;
use App\Domains\Webshop\Http\Orders\StartPaymentController;
use App\Domains\Webshop\Http\Orders\StoreManualOrderController;
use App\Domains\Webshop\Http\Orders\StoreOrderSlipController;
use App\Domains\Webshop\Http\Orders\SyncPaymentController;
use App\Domains\Webshop\Http\Orders\UpdateOrderCustomerEditController;
use App\Domains\Webshop\Http\Orders\UpdateOrderPartialController;
use App\Domains\Webshop\Http\PriceCartController;
use App\Domains\Webshop\Http\RevokeShopClientController;
use App\Domains\Webshop\Http\ShopArticleDocumentController;
use App\Domains\Webshop\Http\ShopArticleImageController;
use App\Domains\Webshop\Http\ShowArticleTermsController;
use App\Domains\Webshop\Http\ShowCategoryDiscountsController;
use App\Domains\Webshop\Http\ShowDeliveryRulesController;
use App\Domains\Webshop\Http\ShowMeasurementController;
use App\Domains\Webshop\Http\ShowPaymentOptionsController;
use App\Domains\Webshop\Http\ShowSeoController;
use App\Domains\Webshop\Http\ShowShippingController;
use App\Domains\Webshop\Http\StockAlerts\SubscribeStockAlertController;
use App\Domains\Webshop\Http\StoreShopClientController;
use App\Domains\Webshop\Http\SuggestSeoController;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Domains\Webshop\Http\UpdateArticleTermsController;
use App\Domains\Webshop\Http\UpdateCategoryDiscountsController;
use App\Domains\Webshop\Http\UpdateDeliveryRulesController;
use App\Domains\Webshop\Http\UpdateMeasurementController;
use App\Domains\Webshop\Http\UpdatePaymentOptionsController;
use App\Domains\Webshop\Http\UpdateSeoController;
use App\Domains\Webshop\Http\UpdateShippingController;
use App\Domains\Webshop\Report\ExportReportController;
use App\Domains\Webshop\Report\ShowReportController;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

/*
 * Webshop (ADR 0045). Two kinds of callers:
 * - /api/shop/*: the server-rendered shop, server to server with a shop-client token (no user session); wrong tokens
 *   are limited per address in AuthenticateShopClient, the rest per visitor of the shop with a ceiling per client
 *   (ThrottleShopVisitors), because all visitors arrive from the one shop server;
 * - /api/public/webshop/*: the webhook of the payment provider (no session, no token, throttled; ADR 0046);
 * - /api/webshop/*: the app. Shop clients, category discounts, delivery rules per category and orders need `beheer` (as in the old app), the terms of an article `voorraad`.
 */
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':prices,300,20000'])->prefix('shop')->group(function (): void {
    Route::get('/catalogue', CatalogueController::class)->name('shop.catalogue');
    Route::post('/prices', PriceCartController::class)->name('shop.prices');
    // Picture and public PDFs of a catalogue article (ADR 0060); the shop keeps the picture per hash.
    Route::get('/articles/{article}/image', ShopArticleImageController::class)->whereUuid('article')->name('shop.articles.image');
    Route::get('/articles/{article}/documents/{document}', ShopArticleDocumentController::class)->whereUuid(['article', 'document'])->name('shop.articles.document');
});

Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':orders,60,6000'])->prefix('shop')->group(function (): void {
    Route::post('/orders', PlaceOrderController::class)->name('shop.orders.store');
    Route::get('/orders/{order}', ShowShopOrderController::class)->whereUuid('order')->name('shop.orders.show');
    // The final invoice of the order, with the same access as the order (ADR 0091); never a draft.
    Route::get('/orders/{order}/invoice', ShowShopOrderInvoiceController::class)->whereUuid('order')->name('shop.orders.invoice');
    Route::get('/orders/{order}/invoice.pdf', ShopOrderInvoicePdfController::class)->whereUuid('order')->name('shop.orders.invoice-pdf');
    Route::post('/orders/{order}/payment', StartPaymentController::class)->whereUuid('order')->name('shop.orders.payment');
    Route::post('/orders/{order}/payment/sync', SyncPaymentController::class)->whereUuid('order')->name('shop.orders.payment-sync');
    Route::get('/customers/{customer}/orders', ListCustomerOrdersController::class)->whereUuid('customer')->name('shop.customer-orders');
    Route::get('/customers/{customer}/backorders', ListCustomerBackordersController::class)->whereUuid('customer')->name('shop.customer-backorders');
});

// The customer's own packing slip of a dropshipping order (ADR 0093): an upload is heavier and gets a lower limit.
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':slips,10,1000'])->prefix('shop')->group(function (): void {
    Route::put('/orders/{order}/packing-slip', StoreOrderSlipController::class)->whereUuid('order')->name('shop.orders.slip.store');
    Route::get('/orders/{order}/packing-slip', ShowOrderSlipController::class)->whereUuid('order')->name('shop.orders.slip.show');
    Route::delete('/orders/{order}/packing-slip', DeleteOrderSlipController::class)->whereUuid('order')->name('shop.orders.slip.destroy');
});

// Shop accounts (ADR 0048): sign-in, registering, recovery and confirming; the routes add own limits per visitor and
// per address (AccountLimit). The signed-in account comes from the header X-Shop-Session (RequireShopSession).
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':accounts,30,3000'])->prefix('shop/account')->group(function (): void {
    Route::post('/login', LoginController::class)->name('shop.account.login');
    Route::post('/register', RegisterController::class)->name('shop.account.register');
    Route::post('/password/forgot', ForgotPasswordController::class)->name('shop.account.password-forgot');
    Route::post('/password/reset', ResetPasswordController::class)->name('shop.account.password-reset');
    Route::post('/email/verify', VerifyEmailController::class)->name('shop.account.email-verify');
});

// An account after a paid guest order (ADR 0091): with the guest token of the order, in the bucket of the account routes.
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':accounts,30,3000'])->prefix('shop')->group(function (): void {
    Route::post('/orders/{order}/account', CreateGuestAccountController::class)->whereUuid('order')->name('shop.orders.account');
});

Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':account,120,12000', RequireShopSession::class])->prefix('shop/account')->group(function (): void {
    Route::get('/', ShowAccountController::class)->name('shop.account.show');
    Route::post('/logout', LogoutController::class)->name('shop.account.logout');
    Route::get('/orders', ListMyOrdersController::class)->name('shop.account.orders');
    Route::get('/backorders', ListMyBackordersController::class)->name('shop.account.backorders');
    Route::post('/orders/{order}/changes', ChangeMyOrderController::class)->whereUuid('order')->middleware(ThrottleShopVisitors::class.':order-changes,20,3000')->name('shop.account.order-changes');
    Route::get('/project-lists', [ProjectListController::class, 'index'])->name('shop.account.project-lists.index');
    Route::post('/project-lists', [ProjectListController::class, 'store'])->name('shop.account.project-lists.store');
    Route::get('/project-lists/{list}', [ProjectListController::class, 'show'])->whereUuid('list')->name('shop.account.project-lists.show');
    Route::put('/project-lists/{list}', [ProjectListController::class, 'update'])->whereUuid('list')->name('shop.account.project-lists.update');
    Route::post('/project-lists/{list}/copy', [ProjectListController::class, 'copy'])->whereUuid('list')->name('shop.account.project-lists.copy');
    Route::delete('/project-lists/{list}', [ProjectListController::class, 'destroy'])->whereUuid('list')->name('shop.account.project-lists.destroy');
    Route::get('/quotes', [ShopQuoteController::class, 'index'])->name('shop.account.quotes.index');
    Route::get('/quotes/{quote}', [ShopQuoteController::class, 'show'])->whereUuid('quote')->name('shop.account.quotes.show');
    Route::get('/quotes/{quote}/pdf', [ShopQuoteController::class, 'pdf'])->whereUuid('quote')->middleware(ThrottleShopVisitors::class.':quote-pdf,20,500')->name('shop.account.quotes.pdf');
    Route::post('/quotes/{quote}/accept', [ShopQuoteController::class, 'accept'])->whereUuid('quote')->middleware(ThrottleShopVisitors::class.':quote-accept,10,500')->name('shop.account.quotes.accept');
    Route::post('/business-request', BusinessRequestController::class)->name('shop.account.business-request');
});

// Is the visitor staff signed in to the app? The shop forwards the cookies of the visitor (the app session) so staff sees
// the button "Naar het beheer" in the shop without a shop account. Only the shop itself may ask (client key).
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':staff,120,12000', EncryptCookies::class, StartSession::class])->get('shop/staff', ShowAppStaffController::class)->name('shop.staff');

// A quote request from the cart (ADR 0094): a concept in Quotes; at most 5 a minute per visitor, and the same cart within 10
// minutes gives the earlier quote back.
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':quote-requests,5,500', RequireShopSession::class])->prefix('shop/account')->group(function (): void {
    Route::post('/quote-requests', QuoteRequestController::class)->name('shop.account.quote-requests');
});

// Insight counters of the shop: the funnel steps and the searches without a result (Melding: TAK-0005). Only counters, no visitor data.
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':events,120,12000'])->prefix('shop')->group(function (): void {
    Route::post('/events', RecordShopEventController::class)->name('shop.events');
    Route::post('/search-misses', RecordSearchMissController::class)->name('shop.search-misses');
    Route::post('/stock-alerts', SubscribeStockAlertController::class)->name('shop.stock-alerts');
});

// The content the shop shows (ADR 0138): blocks, menu tree, pages and their pictures. The shop keeps them in memory and
// asks again every half minute, so the limit is roomy per shop and a picture is asked once per visitor that misses it.
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':content,240,24000'])->prefix('shop')->group(function (): void {
    Route::get('/content', [ShopContentFeedController::class, 'show'])->name('shop.content');
    Route::get('/content/images/{image}', [ShopContentFeedController::class, 'image'])->whereUuid('image')->name('shop.content.image');
});

// Contact page of the shop (ADR 0124): a mail to the company, guarded by SpamGuard.
Route::middleware([AuthenticateShopClient::class, ThrottleShopVisitors::class.':contact,10,1000'])->prefix('shop')->group(function (): void {
    Route::post('/contact', ContactController::class)->name('shop.contact');
});

Route::middleware(['throttle:60,1'])->prefix('public/webshop')->group(function (): void {
    Route::post('/payments/{order}', PaymentWebhookController::class)->whereUuid('order')->name('webshop.payments.webhook');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:beheer'])->prefix('webshop')->group(function (): void {
    Route::get('/clients', ListShopClientsController::class)->name('webshop.clients.index');
    Route::post('/clients', StoreShopClientController::class)->name('webshop.clients.store');
    Route::post('/clients/{client}/revoke', RevokeShopClientController::class)->whereUuid('client')->name('webshop.clients.revoke');
    Route::get('/category-discounts', ShowCategoryDiscountsController::class)->name('webshop.category-discounts.show');
    Route::put('/category-discounts', UpdateCategoryDiscountsController::class)->name('webshop.category-discounts.update');
    Route::get('/delivery-rules', ShowDeliveryRulesController::class)->name('webshop.delivery-rules.show');
    Route::put('/delivery-rules', UpdateDeliveryRulesController::class)->name('webshop.delivery-rules.update');
    Route::get('/shipping', ShowShippingController::class)->name('webshop.shipping.show');
    Route::put('/shipping', UpdateShippingController::class)->name('webshop.shipping.update');
    Route::get('/payment', ShowPaymentOptionsController::class)->name('webshop.payment.show');
    Route::put('/payment', UpdatePaymentOptionsController::class)->name('webshop.payment.update');
    Route::get('/seo', ShowSeoController::class)->name('webshop.seo.show');
    Route::put('/seo', UpdateSeoController::class)->name('webshop.seo.update');
    Route::get('/measurement', ShowMeasurementController::class)->name('webshop.measurement.show');
    Route::put('/measurement', UpdateMeasurementController::class)->name('webshop.measurement.update');
    Route::get('/orders', ListOrdersController::class)->name('webshop.orders.index');
    Route::get('/orders.xlsx', ExportOrdersController::class)->name('webshop.orders.export');
    Route::get('/search-misses', ListSearchMissesController::class)->name('webshop.search-misses.index');
    Route::get('/search-misses.xlsx', ExportSearchMissesController::class)->name('webshop.search-misses.export');
    Route::get('/funnel', ShowFunnelController::class)->name('webshop.funnel.show');
    Route::get('/funnel.xlsx', ExportFunnelController::class)->name('webshop.funnel.export');
    Route::get('/report', ShowReportController::class)->name('webshop.report.show');
    Route::get('/report.xlsx', ExportReportController::class)->name('webshop.report.export');
    Route::get('/orders/{order}', ShowOrderController::class)->whereUuid('order')->name('webshop.orders.show');
    Route::post('/orders/{order}/changes', ChangeOrderController::class)->whereUuid('order')->middleware('throttle:60,1')->name('webshop.orders.changes');
    Route::post('/orders/{order}/cancel', CancelOrderController::class)->whereUuid('order')->name('webshop.orders.cancel');
    Route::post('/orders/{order}/vat-check', RecheckOrderVatController::class)->whereUuid('order')->middleware('throttle:20,1')->name('webshop.orders.vat-check');
    Route::put('/orders/{order}/customer-edit', UpdateOrderCustomerEditController::class)->whereUuid('order')->middleware('throttle:60,1')->name('webshop.orders.customer-edit');
    Route::put('/orders/{order}/allow-partial', UpdateOrderPartialController::class)->whereUuid('order')->name('webshop.orders.allow-partial');
});

// Verkoop > Bestellingen > Nieuwe bestelling (TAK-0040): an order entered by hand. The price preview and the searches are
// called while typing, so this group has a roomier limit than the rest of the order screens.
Route::middleware(['auth:sanctum', 'throttle:240,1', 'right:beheer'])->prefix('webshop')->group(function (): void {
    Route::get('/order-entry/customers', [OrderEntryLookupController::class, 'customers'])->name('webshop.order-entry.customers');
    Route::get('/order-entry/articles', [OrderEntryLookupController::class, 'articles'])->name('webshop.order-entry.articles');
    Route::post('/order-entry/price', PriceManualOrderController::class)->name('webshop.order-entry.price');
    Route::post('/manual-orders', StoreManualOrderController::class)->name('webshop.manual-orders.store');
    Route::get('/order-drafts', [OrderDraftsController::class, 'index'])->name('webshop.order-drafts.index');
    Route::post('/order-drafts', [OrderDraftsController::class, 'store'])->name('webshop.order-drafts.store');
    Route::get('/order-drafts/{draft}', [OrderDraftsController::class, 'show'])->whereUuid('draft')->name('webshop.order-drafts.show');
    Route::put('/order-drafts/{draft}', [OrderDraftsController::class, 'update'])->whereUuid('draft')->name('webshop.order-drafts.update');
    Route::delete('/order-drafts/{draft}', [OrderDraftsController::class, 'destroy'])->whereUuid('draft')->name('webshop.order-drafts.destroy');
});

// Beheer > Webshop-inhoud (ADR 0138): blocks, menu tree, pages and pictures, with draft and publish. A slug is checked
// by ContentSanitizer (pages) or here (parts and actions).
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:beheer'])->prefix('webshop/content')->group(function (): void {
    Route::get('/', [ShopContentController::class, 'show'])->name('webshop.content.show');
    Route::put('/site', [ShopContentController::class, 'saveSite'])->name('webshop.content.site');
    Route::put('/menu', [ShopContentController::class, 'saveMenu'])->name('webshop.content.menu');
    Route::post('/{part}/{action}', [ShopContentController::class, 'act'])->whereIn('part', ['site', 'menu'])->whereIn('action', ['publish', 'discard', 'revert'])->name('webshop.content.act');
    Route::put('/pages/{slug}', [ShopContentController::class, 'savePage'])->where('slug', '[A-Za-z0-9-]{1,80}')->name('webshop.content.pages.save');
    Route::post('/pages/{slug}/{action}', [ShopContentController::class, 'actOnPage'])->where('slug', '[A-Za-z0-9-]{1,80}')->whereIn('action', ['publish', 'discard', 'revert'])->name('webshop.content.pages.act');
    Route::delete('/pages/{slug}', [ShopContentController::class, 'removePage'])->where('slug', '[A-Za-z0-9-]{1,80}')->name('webshop.content.pages.destroy');
    Route::get('/images/{image}', [ShopContentImagesController::class, 'show'])->whereUuid('image')->name('webshop.content.images.show');
    Route::delete('/images/{image}', [ShopContentImagesController::class, 'destroy'])->whereUuid('image')->name('webshop.content.images.destroy');
});

// Uploading a picture is heavier: at most 30 a minute per user.
Route::middleware(['auth:sanctum', 'throttle:30,1', 'right:beheer'])->prefix('webshop/content')->group(function (): void {
    Route::post('/images', [ShopContentImagesController::class, 'store'])->name('webshop.content.images.store');
});

Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:voorraad'])->prefix('webshop')->group(function (): void {
    Route::get('/articles/{article}/terms', ShowArticleTermsController::class)->whereUuid('article')->name('webshop.article-terms.show');
    Route::put('/articles/{article}/terms', UpdateArticleTermsController::class)->whereUuid('article')->name('webshop.article-terms.update');
    Route::post('/articles/{article}/seo-suggestion', SuggestSeoController::class)->middleware('throttle:20,1,webshop-seo-suggestion')->whereUuid('article')->name('webshop.article-seo-suggestion');
    Route::get('/keyword-lists', [KeywordListsController::class, 'preview'])->name('webshop.keyword-lists.preview');
    Route::post('/keyword-lists', [KeywordListsController::class, 'apply'])->name('webshop.keyword-lists.apply');
});
