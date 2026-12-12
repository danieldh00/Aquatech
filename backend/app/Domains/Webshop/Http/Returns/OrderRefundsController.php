<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Refunds\Refunds;
use Illuminate\Http\JsonResponse;

/**
 * The refunds of an order and what can still be refunded.
 */
final class OrderRefundsController
{
    public function __invoke(string $order, Refunds $refunds): JsonResponse
    {
        $found = WebOrder::query()->select(['id', 'number'])->find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('retouren.order_not_found'), 'code' => 'order_not_found'], 404);
        }

        return new JsonResponse(['refundable_cents' => $refunds->refundable($found), 'refunds' => Refunds::ofOrder($found->id)]);
    }
}
