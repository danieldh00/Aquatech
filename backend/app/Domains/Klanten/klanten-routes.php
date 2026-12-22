<?php

use App\Domains\Klanten\Http\AnonymizeCustomerController;
use App\Domains\Klanten\Http\AnonymizeGuestController;
use App\Domains\Klanten\Http\AnonymizePreviewController;
use App\Domains\Klanten\Http\ArchiveCustomerController;
use App\Domains\Klanten\Http\BulkCustomersController;
use App\Domains\Klanten\Http\CheckCustomerVatController;
use App\Domains\Klanten\Http\DeleteCustomersController;
use App\Domains\Klanten\Http\DisableCustomerLoginController;
use App\Domains\Klanten\Http\EnableCustomerLoginController;
use App\Domains\Klanten\Http\ExportCustomersController;
use App\Domains\Klanten\Http\ExportDebtorsController;
use App\Domains\Klanten\Http\GuestPrivacyExportController;
use App\Domains\Klanten\Http\ImportCustomersController;
use App\Domains\Klanten\Http\ImportTemplateController;
use App\Domains\Klanten\Http\InviteCustomerController;
use App\Domains\Klanten\Http\ListCustomersController;
use App\Domains\Klanten\Http\ListDebtorsController;
use App\Domains\Klanten\Http\LookupVatController;
use App\Domains\Klanten\Http\PrivacyExportController;
use App\Domains\Klanten\Http\RestoreCustomerController;
use App\Domains\Klanten\Http\ShowCustomerController;
use App\Domains\Klanten\Http\ShowDebtorController;
use App\Domains\Klanten\Http\StoreCustomerController;
use App\Domains\Klanten\Http\UpdateCustomerController;
use App\Domains\Klanten\Http\UpdateDebtorController;
use Illuminate\Support\Facades\Route;

/*
 * Customers and debtors (ADR 0022). Customers need the right `klanten`; group, wholesale and sign-in of a customer
 * also `beheer` (checked in the controller, AdminOnly). Debtors need the right `facturen`.
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:klanten'])->prefix('customers')->group(function (): void {
    Route::get('/', ListCustomersController::class)->name('customers.index');
    Route::post('/', StoreCustomerController::class)->name('customers.store');
    Route::get('/{customer}', ShowCustomerController::class)->whereUuid('customer')->name('customers.show');
    Route::put('/{customer}', UpdateCustomerController::class)->whereUuid('customer')->name('customers.update');
    Route::post('/{customer}/archive', ArchiveCustomerController::class)->whereUuid('customer')->name('customers.archive');
    Route::post('/{customer}/restore', RestoreCustomerController::class)->whereUuid('customer')->name('customers.restore');
    Route::post('/{customer}/login/disable', DisableCustomerLoginController::class)->whereUuid('customer')->name('customers.login.disable');
    Route::post('/{customer}/login/enable', EnableCustomerLoginController::class)->whereUuid('customer')->name('customers.login.enable');
    Route::get('/export', ExportCustomersController::class)->middleware('right:klanten.exporteren')->name('customers.export');
    Route::post('/bulk', BulkCustomersController::class)->middleware('right:klanten.volledig')->name('customers.bulk');
    // The rights of the person (AVG): administrators only, checked in the controllers (AdminOnly).
    Route::get('/{customer}/privacy-export', PrivacyExportController::class)->whereUuid('customer')->middleware('right:klanten.volledig')->name('customers.privacy-export');
    // Webshop guests without customer card, found by e-mail address (Melding: TAK-0334).
    Route::get('/guest-privacy-export', GuestPrivacyExportController::class)->middleware('right:klanten.volledig')->name('customers.guest-privacy-export');
    Route::get('/{customer}/anonymize-preview', AnonymizePreviewController::class)->whereUuid('customer')->middleware('right:klanten.volledig')->name('customers.anonymize-preview');
});

// Erasing cannot be undone: a tight limit of its own (also against guessing the password).
Route::middleware(['auth:sanctum', 'throttle:5,15,klanten-wissen', 'right:klanten'])->prefix('customers')->group(function (): void {
    Route::post('/{customer}/anonymize', AnonymizeCustomerController::class)->whereUuid('customer')->middleware('right:klanten.volledig')->name('customers.anonymize');
    Route::post('/guest-anonymize', AnonymizeGuestController::class)->middleware('right:klanten.volledig')->name('customers.guest-anonymize');
    Route::post('/bulk-delete', DeleteCustomersController::class)->middleware('right:klanten.volledig')->name('customers.bulk-delete');
});

// The Excel import checks every address with the BAG: a limit of its own.
Route::middleware(['auth:sanctum', 'throttle:30,60,klanten-import', 'right:klanten'])->prefix('customers/import')->group(function (): void {
    Route::get('/template', ImportTemplateController::class)->middleware('right:klanten.volledig')->name('customers.import.template');
    Route::post('/', ImportCustomersController::class)->middleware('right:klanten.volledig')->name('customers.import');
});

// VIES: an outside service, so a limit of its own per user.
Route::middleware(['auth:sanctum', 'throttle:20,1,klanten-vies', 'right:klanten'])->prefix('customers')->group(function (): void {
    Route::get('/vat-lookup', LookupVatController::class)->name('customers.vat-lookup');
    Route::post('/{customer}/vat-check', CheckCustomerVatController::class)->whereUuid('customer')->name('customers.vat-check');
});

// The invitation mail: a tight limit of its own, so the company address cannot be used to flood a mailbox.
Route::middleware(['auth:sanctum', 'throttle:5,1,klanten-invite', 'right:klanten'])->prefix('customers')->group(function (): void {
    Route::post('/{customer}/invite', InviteCustomerController::class)->whereUuid('customer')->name('customers.invite');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:facturen'])->prefix('debtors')->group(function (): void {
    Route::get('/', ListDebtorsController::class)->name('debtors.index');
    Route::get('/export', ExportDebtorsController::class)->name('debtors.export');
    Route::get('/{debtor}', ShowDebtorController::class)->whereUuid('debtor')->name('debtors.show');
    Route::put('/{debtor}', UpdateDebtorController::class)->whereUuid('debtor')->name('debtors.update');
});
