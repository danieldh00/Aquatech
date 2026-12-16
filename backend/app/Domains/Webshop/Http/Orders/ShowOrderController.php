<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Support\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * One webshop order in the app, with its lines and payment attempts (never the payment page address).
 */
final class ShowOrderController
{
    public function __invoke(string $order): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        $payments = WebOrderPayment::query()
            ->select(['provider_id', 'status', 'amount_cents', 'created_at'])
            ->where('web_order_id', $found->id)
            ->orderBy('created_at')
            ->get()
            ->map(fn (WebOrderPayment $payment) => [
                'provider_id' => $payment->provider_id,
                'status' => $payment->status,
                'amount_cents' => $payment->amount_cents,
                'created_at' => $payment->created_at?->toIso8601String(),
            ])
            ->values();

        // What staff entered by hand (TAK-0040): only here, never in OrderData::full, which the shop also shows to the customer.
        $entry = WebOrder::query()->select(['customer_reference', 'contact_person', 'desired_on', 'internal_note', 'source_message'])->whereKey($found->id)->first();

        $quoteId = $found->getAttributes()['quote_id'] ?? null;
        $quote = is_string($quoteId) ? DB::table('quotes')->select(['id', 'number'])->where('tenant_id', app(Tenancy::class)->id())->where('id', $quoteId)->first() : null;

        return new JsonResponse([
            'order' => OrderData::full($found, $found->lines),
            'payments' => $payments,
            'quote' => $quote === null ? null : ['id' => $quote->id, 'number' => $quote->number],
            'entry' => [
                'customer_reference' => $entry?->customer_reference,
                'contact_person' => $entry?->contact_person,
                'desired_on' => $entry?->desired_on,
                'internal_note' => $entry?->internal_note,
                'source_message' => $entry?->source_message,
            ],
        ]);
    }
}
