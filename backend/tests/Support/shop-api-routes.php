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
use App\Domains\Webshop\Http\CatalogueController;
use App\Domains\Webshop\Http\Contact\ContactController;
use App\Domains\Webshop\Http\Content\ShopContentFeedController;
use App\Domains\Webshop\Http\Insights\RecordSearchMissController;
use App\Domains\Webshop\Http\Insights\RecordShopEventController;
use App\Domains\Webshop\Http\Orders\ChangeMyOrderController;
use App\Domains\Webshop\Http\Orders\DeleteOrderSlipController;
use App\Domains\Webshop\Http\Orders\PlaceOrderController;
use App\Domains\Webshop\Http\Orders\ShopOrderInvoicePdfController;
use App\Domains\Webshop\Http\Orders\ShowOrderSlipController;
use App\Domains\Webshop\Http\Orders\ShowShopOrderController;
use App\Domains\Webshop\Http\Orders\ShowShopOrderInvoiceController;
use App\Domains\Webshop\Http\Orders\StartPaymentController;
use App\Domains\Webshop\Http\Orders\StoreOrderSlipController;
use App\Domains\Webshop\Http\Orders\SyncPaymentController;
use App\Domains\Webshop\Http\PriceCartController;
use App\Domains\Webshop\Http\Returns\RequestReturnController;
use App\Domains\Webshop\Http\Returns\ShopReturnsController;
use App\Domains\Webshop\Http\Returns\WithdrawReturnController;
use App\Domains\Webshop\Http\ShopArticleDocumentController;
use App\Domains\Webshop\Http\ShopArticleImageController;
use App\Domains\Webshop\Http\StockAlerts\SubscribeStockAlertController;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

/*
 * Test-only copy of the removed token API /api/shop/* (Melding: TAK-0304), without the client-token check. Production has no
 * such routes; these tests still exercise the in-process controllers (account, order, content, returns) that the Vue storefront
 * runs through Storefront/Forms. Loaded by WebshopTestHelpers::shopHeaders().
 */
Route::middleware([ThrottleShopVisitors::class.':prices,300,20000'])->prefix('shop')->group(function (): void {
    Route::get('/catalogue', CatalogueController::class)->name('shop.catalogue');
    Route::post('/prices', PriceCartController::class)->name('shop.prices');
    // Picture and public PDFs of a catalogue article (ADR 0060); the shop keeps the picture per hash.
    Route::get('/articles/{article}/image', ShopArticleImageController::class)->whereUuid('article')->name('shop.articles.image');
    Route::get('/articles/{article}/documents/{document}', ShopArticleDocumentController::class)->whereUuid(['article', 'document'])->name('shop.articles.document');
});

Route::middleware([ThrottleShopVisitors::class.':orders,60,6000'])->prefix('shop')->group(function (): void {
    Route::post('/orders', PlaceOrderController::class)->name('shop.orders.store');
    Route::get('/orders/{order}', ShowShopOrderController::class)->whereUuid('order')->name('shop.orders.show');
    // The final invoice of the order, with the same access as the order (ADR 0091); never a draft.
    Route::get('/orders/{order}/invoice', ShowShopOrderInvoiceController::class)->whereUuid('order')->name('shop.orders.invoice');
    Route::get('/orders/{order}/invoice.pdf', ShopOrderInvoicePdfController::class)->whereUuid('order')->name('shop.orders.invoice-pdf');
    Route::post('/orders/{order}/payment', StartPaymentController::class)->whereUuid('order')->name('shop.orders.payment');
    Route::post('/orders/{order}/payment/sync', SyncPaymentController::class)->whereUuid('order')->name('shop.orders.payment-sync');
});

// The customer's own packing slip of a dropshipping order (ADR 0093): an upload is heavier and gets a lower limit.
Route::middleware([ThrottleShopVisitors::class.':slips,10,1000'])->prefix('shop')->group(function (): void {
    Route::put('/orders/{order}/packing-slip', StoreOrderSlipController::class)->whereUuid('order')->name('shop.orders.slip.store');
    Route::get('/orders/{order}/packing-slip', ShowOrderSlipController::class)->whereUuid('order')->name('shop.orders.slip.show');
    Route::delete('/orders/{order}/packing-slip', DeleteOrderSlipController::class)->whereUuid('order')->name('shop.orders.slip.destroy');
});

// Shop accounts (ADR 0048): sign-in, registering, recovery and confirming; the routes add own limits per visitor and
// per address (AccountLimit). The signed-in account comes from the header X-Shop-Session (RequireShopSession).
Route::middleware([ThrottleShopVisitors::class.':accounts,30,3000'])->prefix('shop/account')->group(function (): void {
    Route::post('/login', LoginController::class)->name('shop.account.login');
    Route::post('/register', RegisterController::class)->name('shop.account.register');
    Route::post('/password/forgot', ForgotPasswordController::class)->name('shop.account.password-forgot');
    Route::post('/password/reset', ResetPasswordController::class)->name('shop.account.password-reset');
    Route::post('/email/verify', VerifyEmailController::class)->name('shop.account.email-verify');
});

// An account after a paid guest order (ADR 0091): with the guest token of the order, in the bucket of the account routes.
Route::middleware([ThrottleShopVisitors::class.':accounts,30,3000'])->prefix('shop')->group(function (): void {
    Route::post('/orders/{order}/account', CreateGuestAccountController::class)->whereUuid('order')->name('shop.orders.account');
});

Route::middleware([ThrottleShopVisitors::class.':account,120,12000', RequireShopSession::class])->prefix('shop/account')->group(function (): void {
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
Route::middleware([ThrottleShopVisitors::class.':staff,120,12000', EncryptCookies::class, StartSession::class])->get('shop/staff', ShowAppStaffController::class)->name('shop.staff');

// A quote request from the cart (ADR 0094): a concept in Quotes; at most 5 a minute per visitor, and the same cart within 10
// minutes gives the earlier quote back.
Route::middleware([ThrottleShopVisitors::class.':quote-requests,5,500', RequireShopSession::class])->prefix('shop/account')->group(function (): void {
    Route::post('/quote-requests', QuoteRequestController::class)->name('shop.account.quote-requests');
});

// Insight counters of the shop: the funnel steps and the searches without a result (Melding: TAK-0005). Only counters, no visitor data.
Route::middleware([ThrottleShopVisitors::class.':events,120,12000'])->prefix('shop')->group(function (): void {
    Route::post('/events', RecordShopEventController::class)->name('shop.events');
    Route::post('/search-misses', RecordSearchMissController::class)->name('shop.search-misses');
    Route::post('/stock-alerts', SubscribeStockAlertController::class)->name('shop.stock-alerts');
});

// The content the shop shows (ADR 0138): blocks, menu tree, pages and their pictures. The shop keeps them in memory and
// asks again every half minute, so the limit is roomy per shop and a picture is asked once per visitor that misses it.
Route::middleware([ThrottleShopVisitors::class.':content,240,24000'])->prefix('shop')->group(function (): void {
    Route::get('/content', [ShopContentFeedController::class, 'show'])->name('shop.content');
    Route::get('/content/images/{image}', [ShopContentFeedController::class, 'image'])->whereUuid('image')->name('shop.content.image');
});

// Contact page of the shop (ADR 0124): a mail to the company, guarded by SpamGuard.
Route::middleware([ThrottleShopVisitors::class.':contact,10,1000'])->prefix('shop')->group(function (): void {
    Route::post('/contact', ContactController::class)->name('shop.contact');
});

Route::middleware([ThrottleShopVisitors::class.':returns,30,3000'])->prefix('shop/orders/{order}/returns')->whereUuid('order')->group(function (): void {
    Route::get('/', ShopReturnsController::class)->name('shop.returns.index');
    Route::post('/', RequestReturnController::class)->name('shop.returns.store');
    Route::post('/{return}/withdraw', WithdrawReturnController::class)->whereUuid('return')->name('shop.returns.withdraw');
});
