<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrderPayment;
use Illuminate\Http\JsonResponse;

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

        return new JsonResponse(['order' => OrderData::full($found, $found->lines), 'payments' => $payments]);
    }
}
