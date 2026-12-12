<?php

use App\Domains\Klanten\Http\ArchiveCustomerController;
use App\Domains\Klanten\Http\CheckCustomerVatController;
use App\Domains\Klanten\Http\DisableCustomerLoginController;
use App\Domains\Klanten\Http\EnableCustomerLoginController;
use App\Domains\Klanten\Http\InviteCustomerController;
use App\Domains\Klanten\Http\ListCustomersController;
use App\Domains\Klanten\Http\ListDebtorsController;
use App\Domains\Klanten\Http\LookupVatController;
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
    Route::get('/{debtor}', ShowDebtorController::class)->whereUuid('debtor')->name('debtors.show');
    Route::put('/{debtor}', UpdateDebtorController::class)->whereUuid('debtor')->name('debtors.update');
});
