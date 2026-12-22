<?php

use App\Domains\Invoices\Http\Payments\PayLinkController;
use App\Domains\Invoices\Http\Payments\PaymentWebhookController;
use App\Domains\Invoices\Http\Payments\PortalInvoicesController;
use App\Domains\Invoices\Http\Reminders\ReminderSettingsController;
use Illuminate\Support\Facades\Route;

/*
 * Online payment of invoices (ADR 0053).
 * - /api/public/invoices/{id}/pay/{signature}: the pay link from the invoice mail (no session; the signature is the key);
 * - /api/public/invoices/{id}/payments: the webhook of Mollie (no session, only a payment id; the outcome comes from Mollie);
 * - /api/public/invoice-payment/{id}/webhook: the same webhook on the address of the old app, for payments started
 *   there before or after the cutover (TAK-0124; nginx hands /app/api/public/invoice-payment/ over to it);
 * - /api/portal/invoices: the invoices of the signed-in customer with "Nu betalen" (right `portaal`).
 */
Route::middleware(['throttle:20,1,factuur-betaallink', 'module:facturen'])->prefix('public/invoices')->group(function (): void {
    Route::get('/{invoice}/pay/{signature}', PayLinkController::class)->whereUuid('invoice')->where('signature', '[A-Za-z0-9_-]{32}')->name('invoices.pay-link');
});

Route::middleware(['throttle:60,1,factuur-webhook'])->prefix('public/invoices')->group(function (): void {
    Route::post('/{invoice}/payments', PaymentWebhookController::class)->whereUuid('invoice')->name('invoices.payments.webhook');
});

Route::middleware(['throttle:60,1,factuur-webhook'])->prefix('public/invoice-payment')->group(function (): void {
    Route::post('/{invoice}/webhook', PaymentWebhookController::class)->whereUuid('invoice')->name('invoices.payments.webhook-old');
});

Route::middleware(['auth:sanctum', 'throttle:60,1,portaal-facturen', 'right:portaal', 'module:portaal', 'module:facturen'])->prefix('portal/invoices')->group(function (): void {
    Route::get('/', [PortalInvoicesController::class, 'index'])->name('portal.invoices');
});

Route::middleware(['auth:sanctum', 'throttle:10,1,portaal-betalen', 'right:portaal', 'module:portaal', 'module:facturen'])->prefix('portal/invoices')->group(function (): void {
    Route::post('/{id}/pay', [PortalInvoicesController::class, 'pay'])->whereUuid('id')->name('portal.invoices.pay');
    Route::post('/{id}/check', [PortalInvoicesController::class, 'check'])->whereUuid('id')->name('portal.invoices.check');
});

// Payment reminders (ADR 0053): settings in Facturen > Instellingen; the round itself runs from the scheduler.
Route::middleware(['auth:sanctum', 'throttle:120,1', 'right:facturen', 'module:facturen'])->prefix('invoices/reminders')->group(function (): void {
    Route::get('/settings', [ReminderSettingsController::class, 'show'])->name('invoices.reminders.settings');
    Route::put('/settings', [ReminderSettingsController::class, 'update'])->middleware('right:facturen.volledig')->name('invoices.reminders.settings.update');
});
