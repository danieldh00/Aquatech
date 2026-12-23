<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPayments;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Webhook of the payment provider (public, throttled). Mollie only sends the payment id; the outcome is always
 * asked from Mollie itself, and only for a payment that belongs to this order. When Mollie could not be
 * asked the answer is 503, so Mollie calls again; otherwise it never says more than 200.
 */
final class PaymentWebhookController
{
    public function __invoke(Request $request, OrderPayments $payments, string $order): Response
    {
        $providerId = $request->input('id');
        $found = OrderData::find($order);
        if ($found !== null && is_string($providerId) && strlen($providerId) <= 40) {
            if (! $payments->check($found, $providerId)) {
                return new Response('', 503);
            }
        }

        return new Response('', 200);
    }
}
