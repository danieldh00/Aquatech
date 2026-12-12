<?php

namespace App\Domains\Invoices\Http\Payments;

use App\Domains\Invoices\Invoice;
use App\Domains\Invoices\Payments\InvoicePayments;
use App\Domains\Webshop\Orders\PaymentProviderError;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Webhook of Mollie for an invoice payment (public, throttled, ADR 0053). Mollie only sends the payment id; the
 * outcome is always asked from Mollie itself, and only for a payment of this invoice. A Mollie error gives 503, so
 * Mollie tries again; otherwise the answer never says more than 200.
 */
final class PaymentWebhookController
{
    public function __invoke(Request $request, InvoicePayments $payments, string $invoice): Response
    {
        $providerId = $request->input('id');
        $found = Invoice::query()->select(Invoice::COLUMNS)->whereKey($invoice)->first();
        if ($found !== null && is_string($providerId) && strlen($providerId) <= 40) {
            try {
                $payments->sync($found, $providerId);
            } catch (PaymentProviderError) {
                return new Response('', 503);
            }
        }

        return new Response('', 200);
    }
}
