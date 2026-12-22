<?php

use App\Domains\Webshop\Http\OnAccount\ShowOnAccountController;
use App\Domains\Webshop\Http\OnAccount\UpdateOnAccountController;
use App\Domains\Webshop\Http\Orders\RegisterOrderPaymentController;
use App\Domains\Webshop\Http\Orders\ShowOrderTermsController;
use Illuminate\Support\Facades\Route;

/*
 * Ordering on account or paying up front (ADR 0173, Melding: TAK-0371).
 * - /api/customers/{customer}/on-account: right `klanten`, and administrators only (checked in the controllers);
 * - /api/webshop/orders/{order}/payment-received: staff register a bank payment of a prepaid order (`verkooporders`);
 * - /api/webshop/orders/{order}/terms: the texts the customer agreed to at the checkout (Melding: TAK-0372).
 */
Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:klanten'])->prefix('customers')->group(function (): void {
    Route::get('/{customer}/on-account', ShowOnAccountController::class)->whereUuid('customer')->name('customers.on-account.show');
    Route::put('/{customer}/on-account', UpdateOnAccountController::class)->whereUuid('customer')->name('customers.on-account.update');
});

Route::middleware(['auth:sanctum', 'throttle:60,1', 'right:verkooporders'])->prefix('webshop')->group(function (): void {
    Route::post('/orders/{order}/payment-received', RegisterOrderPaymentController::class)->whereUuid('order')->name('webshop.orders.payment-received');
    Route::get('/orders/{order}/terms', ShowOrderTermsController::class)->whereUuid('order')->name('webshop.orders.terms');
});
