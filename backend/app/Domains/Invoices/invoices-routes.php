<?php

use App\Domains\Invoices\Http\CreditInvoiceController;
use App\Domains\Invoices\Http\CustomerProfileController;
use App\Domains\Invoices\Http\DeleteInvoiceController;
use App\Domains\Invoices\Http\ExportInvoicesController;
use App\Domains\Invoices\Http\FinalizeInvoiceController;
use App\Domains\Invoices\Http\InvoiceFollowUpController;
use App\Domains\Invoices\Http\InvoiceMailDraftController;
use App\Domains\Invoices\Http\InvoicePdfController;
use App\Domains\Invoices\Http\ListInvoicesController;
use App\Domains\Invoices\Http\MarkExportedController;
use App\Domains\Invoices\Http\PaidInvoiceController;
use App\Domains\Invoices\Http\PreviewInvoiceController;
use App\Domains\Invoices\Http\SendInvoiceController;
use App\Domains\Invoices\Http\ShowInvoiceController;
use App\Domains\Invoices\Http\ShowInvoiceSettingsController;
use App\Domains\Invoices\Http\StoreInvoiceController;
use App\Domains\Invoices\Http\UpdateInvoiceController;
use App\Domains\Invoices\Http\UpdateInvoiceSettingsController;
use App\Domains\Invoices\Http\WebOrderInvoiceController;
use App\Domains\Quotes\Http\QuoteLookupController;
use Illuminate\Support\Facades\Route;

/*
 * Invoices (ADR 0050). Everything needs the right `facturen`; writing is refused while the module Facturen is off.
 */
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:facturen', 'module:facturen'])->prefix('invoices')->group(function (): void {
    Route::get('/', ListInvoicesController::class)->name('invoices.index');
    Route::post('/', StoreInvoiceController::class)->name('invoices.store');
    Route::post('/preview', PreviewInvoiceController::class)->withoutMiddleware('right:facturen')->middleware('right:facturen.inzien')->name('invoices.preview');
    Route::get('/settings', ShowInvoiceSettingsController::class)->name('invoices.settings');
    Route::put('/settings', UpdateInvoiceSettingsController::class)->middleware('right:facturen.volledig')->name('invoices.settings.update');
    // The article choice of the editor is the same search as in the quote editor, behind the right of invoices.
    Route::get('/articles', [QuoteLookupController::class, 'articles'])->name('invoices.articles');
    Route::get('/export', ExportInvoicesController::class)->middleware('right:facturen.boekhouding')->name('invoices.export');
    Route::post('/export/mark', MarkExportedController::class)->middleware('right:facturen.boekhouding')->name('invoices.export.mark');
    Route::get('/customer-profile/{customer}', CustomerProfileController::class)->whereUuid('customer')->name('invoices.customer-profile');
    Route::get('/{invoice}', ShowInvoiceController::class)->whereUuid('invoice')->name('invoices.show');
    Route::put('/{invoice}', UpdateInvoiceController::class)->whereUuid('invoice')->name('invoices.update');
    Route::delete('/{invoice}', DeleteInvoiceController::class)->whereUuid('invoice')->middleware('right:facturen.volledig')->name('invoices.destroy');
    Route::post('/{invoice}/finalize', FinalizeInvoiceController::class)->whereUuid('invoice')->name('invoices.finalize');
    Route::post('/{invoice}/credit', CreditInvoiceController::class)->whereUuid('invoice')->middleware('right:facturen.crediteren')->name('invoices.credit');
    Route::post('/{invoice}/paid', PaidInvoiceController::class)->whereUuid('invoice')->name('invoices.paid');
    Route::put('/{invoice}/follow-up', InvoiceFollowUpController::class)->whereUuid('invoice')->name('invoices.follow-up');
    Route::get('/{invoice}/pdf', InvoicePdfController::class)->whereUuid('invoice')->name('invoices.pdf');
    Route::get('/{invoice}/mail', InvoiceMailDraftController::class)->whereUuid('invoice')->name('invoices.mail');
});

// The invoice of a webshop order, shown in the order detail and made by hand there.
Route::middleware(['auth:sanctum', 'throttle:60,1,order-invoice', 'right:facturen', 'module:facturen'])->prefix('webshop/orders/{order}/invoice')->whereUuid('order')->group(function (): void {
    Route::get('/', [WebOrderInvoiceController::class, 'show'])->name('webshop.orders.invoice');
    Route::post('/', [WebOrderInvoiceController::class, 'store'])->name('webshop.orders.invoice.store');
});

// Mail to a customer: a tight limit of its own, so the company address cannot be used to flood a mailbox.
Route::middleware(['auth:sanctum', 'throttle:10,1,facturen-mail', 'right:facturen', 'module:facturen'])->prefix('invoices')->group(function (): void {
    Route::post('/{invoice}/send', SendInvoiceController::class)->whereUuid('invoice')->name('invoices.send');
});
