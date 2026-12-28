<?php

use App\Domains\Quotes\Http\ArchiveQuoteController;
use App\Domains\Quotes\Http\ArticleFactsController;
use App\Domains\Quotes\Http\CopyQuoteController;
use App\Domains\Quotes\Http\DeleteQuoteController;
use App\Domains\Quotes\Http\DocumentChainController;
use App\Domains\Quotes\Http\ExtendQuotesController;
use App\Domains\Quotes\Http\InstallationChoicesController;
use App\Domains\Quotes\Http\InstallationTemplatesController;
use App\Domains\Quotes\Http\InstalmentsController;
use App\Domains\Quotes\Http\InvoiceQuoteController;
use App\Domains\Quotes\Http\ListQuotesController;
use App\Domains\Quotes\Http\PaymentSchedulesController;
use App\Domains\Quotes\Http\PreviewQuoteController;
use App\Domains\Quotes\Http\PublicQuoteController;
use App\Domains\Quotes\Http\QuoteFollowUpController;
use App\Domains\Quotes\Http\QuoteLookupController;
use App\Domains\Quotes\Http\QuoteMailDraftController;
use App\Domains\Quotes\Http\QuoteOrderController;
use App\Domains\Quotes\Http\QuotePdfController;
use App\Domains\Quotes\Http\QuotePlanUpdateController;
use App\Domains\Quotes\Http\QuotePricesController;
use App\Domains\Quotes\Http\QuoteReminderController;
use App\Domains\Quotes\Http\QuoteSettingsController;
use App\Domains\Quotes\Http\QuoteStatusController;
use App\Domains\Quotes\Http\QuoteTemplatesController;
use App\Domains\Quotes\Http\QuoteTermsFilesController;
use App\Domains\Quotes\Http\RestoreQuoteController;
use App\Domains\Quotes\Http\SaveInstallTimeController;
use App\Domains\Quotes\Http\SendQuoteController;
use App\Domains\Quotes\Http\ShareQuoteController;
use App\Domains\Quotes\Http\ShowQuoteController;
use App\Domains\Quotes\Http\StoreQuoteController;
use App\Domains\Quotes\Http\StoreQuoteFromPlanController;
use App\Domains\Quotes\Http\TravelTimeController;
use App\Domains\Quotes\Http\UpdateQuoteController;
use App\Domains\Quotes\Quote;
use Illuminate\Support\Facades\Route;

/*
 * Quotes (ADR 0070). Everything needs the right `offertes`; writing is refused while the module Offertes is off.
 * Without `offertes.alle` a staff member only reaches own quotes (others are 404, QuoteAccess).
 */
Route::middleware(['auth:sanctum', 'throttle:120,1,offertes', 'right:offertes', 'module:offertes'])->prefix('quotes')->group(function (): void {
    Route::get('/', ListQuotesController::class)->name('quotes.index');
    Route::post('/', StoreQuoteController::class)->name('quotes.store');
    Route::post('/preview', PreviewQuoteController::class)->withoutMiddleware('right:offertes')->middleware('right:offertes.inzien')->name('quotes.preview');
    Route::post('/extend', ExtendQuotesController::class)->name('quotes.extend');
    Route::post('/from-plan', StoreQuoteFromPlanController::class)->name('quotes.from-plan');
    Route::get('/settings', [QuoteSettingsController::class, 'show'])->name('quotes.settings');
    Route::put('/settings', [QuoteSettingsController::class, 'update'])->withoutMiddleware('right:offertes')->middleware(['right:offertes.inzien', 'right:instellingen.bewerken'])->name('quotes.settings.update');
    Route::get('/payment-schedules', [PaymentSchedulesController::class, 'show'])->name('quotes.payment-schedules');
    Route::put('/payment-schedules', [PaymentSchedulesController::class, 'update'])->withoutMiddleware('right:offertes')->middleware(['right:offertes.inzien', 'right:instellingen.bewerken'])->name('quotes.payment-schedules.update');
    Route::get('/terms-files', [QuoteTermsFilesController::class, 'index'])->name('quotes.terms-files');
    Route::post('/terms-files/{kind}', [QuoteTermsFilesController::class, 'store'])->whereIn('kind', array_keys(Quote::KINDS))->withoutMiddleware('right:offertes')->middleware(['right:offertes.inzien', 'right:instellingen.bewerken'])->name('quotes.terms-files.store');
    Route::get('/terms-files/{file}', [QuoteTermsFilesController::class, 'show'])->whereUuid('file')->name('quotes.terms-files.show');
    Route::get('/templates', [QuoteTemplatesController::class, 'index'])->name('quotes.templates');
    Route::put('/templates', [QuoteTemplatesController::class, 'save'])->middleware('module:offertesjablonen')->name('quotes.templates.save');
    Route::delete('/templates/{template}', [QuoteTemplatesController::class, 'destroy'])->middleware('module:offertesjablonen')->name('quotes.templates.destroy');
    Route::get('/customers', [QuoteLookupController::class, 'customers'])->name('quotes.customers');
    Route::get('/articles', [QuoteLookupController::class, 'articles'])->name('quotes.articles');
    Route::get('/installation-templates', [InstallationTemplatesController::class, 'index'])->name('quotes.installation-templates');
    Route::put('/installation-templates', [InstallationTemplatesController::class, 'save'])->withoutMiddleware('right:offertes')->middleware(['right:offertes.inzien', 'right:instellingen.bewerken'])->name('quotes.installation-templates.save');
    Route::delete('/installation-templates/{template}', [InstallationTemplatesController::class, 'destroy'])->withoutMiddleware('right:offertes')->middleware(['right:offertes.inzien', 'right:instellingen.bewerken'])->name('quotes.installation-templates.destroy');
    Route::post('/installation-templates/{template}/post', [InstallationTemplatesController::class, 'post'])->name('quotes.installation-templates.post');
    Route::post('/installation-choices', InstallationChoicesController::class)->withoutMiddleware('right:offertes')->middleware('right:offertes.inzien')->name('quotes.installation-choices');
    Route::post('/article-facts', ArticleFactsController::class)->withoutMiddleware('right:offertes')->middleware('right:offertes.inzien')->name('quotes.article-facts');
    Route::put('/article-times/{article}', SaveInstallTimeController::class)->whereUuid('article')->middleware('right:artikelen.bewerken')->name('quotes.article-times');
    Route::post('/travel-time', TravelTimeController::class)->middleware('throttle:20,1,offerte-reistijd')->name('quotes.travel-time');
    Route::get('/{quote}/plan-update', [QuotePlanUpdateController::class, 'show'])->whereUuid('quote')->name('quotes.plan-update');
    Route::post('/{quote}/plan-update', [QuotePlanUpdateController::class, 'store'])->whereUuid('quote')->name('quotes.plan-update.store');
    Route::get('/{quote}', ShowQuoteController::class)->whereUuid('quote')->name('quotes.show');
    Route::put('/{quote}', UpdateQuoteController::class)->whereUuid('quote')->name('quotes.update');
    Route::delete('/{quote}', DeleteQuoteController::class)->whereUuid('quote')->middleware('right:offertes.volledig')->name('quotes.destroy');
    Route::post('/{quote}/status', QuoteStatusController::class)->whereUuid('quote')->name('quotes.status');
    Route::put('/{quote}/follow-up', QuoteReminderController::class)->whereUuid('quote')->name('quotes.reminder');
    Route::get('/{quote}/prices', [QuotePricesController::class, 'show'])->whereUuid('quote')->name('quotes.prices');
    Route::post('/{quote}/prices', [QuotePricesController::class, 'store'])->whereUuid('quote')->name('quotes.prices.store');
    Route::post('/{quoteId}/restore', RestoreQuoteController::class)->whereUuid('quoteId')->middleware('right:offertes.volledig')->name('quotes.restore');
    Route::post('/{quote}/copy', CopyQuoteController::class)->whereUuid('quote')->name('quotes.copy');
    Route::post('/{quote}/archive', ArchiveQuoteController::class)->whereUuid('quote')->name('quotes.archive');
    Route::get('/{quote}/pdf', QuotePdfController::class)->whereUuid('quote')->middleware(['right:gegevens.projectbedragen', 'right:gegevens.klantcontact'])->name('quotes.pdf');
    Route::post('/{quote}/share', ShareQuoteController::class)->whereUuid('quote')->middleware('right:offertes.versturen')->name('quotes.share');
    Route::delete('/{quote}/share', ShareQuoteController::class)->whereUuid('quote')->middleware('right:offertes.versturen')->name('quotes.unshare');
    Route::get('/{quote}/mail', QuoteMailDraftController::class)->whereUuid('quote')->middleware('right:offertes.versturen')->name('quotes.mail');
    Route::post('/{quote}/invoice', InvoiceQuoteController::class)->whereUuid('quote')->name('quotes.invoice');
    Route::get('/{quote}/instalments', [InstalmentsController::class, 'show'])->whereUuid('quote')->name('quotes.instalments');
    Route::put('/{quote}/instalments', [InstalmentsController::class, 'update'])->whereUuid('quote')->name('quotes.instalments.update');
    Route::post('/{quote}/instalments/{instalment}/invoice', [InstalmentsController::class, 'invoice'])->whereUuid(['quote', 'instalment'])->middleware('right:facturen.bewerken')->name('quotes.instalments.invoice');
    Route::post('/{quote}/deposit-invoice', InvoiceQuoteController::class)->whereUuid('quote')->name('quotes.deposit-invoice');
    // Offerte omzetten naar bestelling (ADR 0129): reading with offertes, converting (POST) also needs beheer.
    Route::get('/{quote}/order', [QuoteOrderController::class, 'show'])->whereUuid('quote')->name('quotes.order.show');
    Route::post('/{quote}/order', [QuoteOrderController::class, 'store'])->whereUuid('quote')->name('quotes.order');
});

// The follow-up of quotes without an answer (ADR 0133): Beheer > Instellingen, so the right `instellingen`.
Route::middleware(['auth:sanctum', 'throttle:60,1,offerte-opvolging', 'right:instellingen'])->prefix('admin/quote-follow-up')->group(function (): void {
    Route::get('/', [QuoteFollowUpController::class, 'show'])->name('quotes.follow-up');
    Route::put('/', [QuoteFollowUpController::class, 'update'])->name('quotes.follow-up.update');
});

// Mail to a customer: a tight limit of its own, so the company address cannot be used to flood a mailbox.
Route::middleware(['auth:sanctum', 'throttle:10,1,offertes-mail', 'right:offertes', 'module:offertes'])->prefix('quotes')->group(function (): void {
    Route::post('/{quote}/send', SendQuoteController::class)->whereUuid('quote')->middleware('right:offertes.versturen')->name('quotes.send');
});

/*
 * The public quote of the customer: no session, the token only in the header X-Offerte-Token. Limited per visitor;
 * answering has a tighter limit of its own.
 */
Route::middleware(['throttle:60,1,offerte-openbaar', 'module:offertes'])->prefix('public/quote')->group(function (): void {
    Route::get('/', [PublicQuoteController::class, 'show'])->name('public-quote.show');
    Route::post('/preview', [PublicQuoteController::class, 'preview'])->name('public-quote.preview');
    Route::get('/pdf', [PublicQuoteController::class, 'pdf'])->name('public-quote.pdf');
    Route::get('/terms', [PublicQuoteController::class, 'terms'])->name('public-quote.terms');
});
Route::middleware(['throttle:10,1,offerte-reactie', 'module:offertes'])->prefix('public/quote')->group(function (): void {
    Route::post('/respond', [PublicQuoteController::class, 'respond'])->name('public-quote.respond');
});
// Asking for a new quote mails the company, so its limit is the tightest.
Route::middleware(['throttle:5,1,offerte-nieuwe', 'module:offertes'])->prefix('public/quote')->group(function (): void {
    Route::post('/renewal', [PublicQuoteController::class, 'renewal'])->name('public-quote.renewal');
});

// The chain quote -> orders -> work orders / invoices / shipments (TAK-0144); every part is filtered on its own right.
Route::middleware(['auth:sanctum', 'throttle:240,1,documentketen'])->get('document-chain', DocumentChainController::class)->name('document-chain');
