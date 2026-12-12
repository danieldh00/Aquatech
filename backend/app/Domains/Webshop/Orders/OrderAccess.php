<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Http\Request;

/**
 * Which order the shop may see on behalf of its visitor (ADR 0046): the order of the signed-in customer (query or body
 * `customer_id`), or a guest order with its token (header X-Guest-Token). The shop client is trusted, but a wrong
 * visitor still gets 404, never another customer's order.
 */
final class OrderAccess
{
    public const string GUEST_HEADER = 'X-Guest-Token';

    public static function allows(WebOrder $order, Request $request): bool
    {
        $customerId = $request->input('customer_id');
        if ($order->customer_id !== null) {
            return is_string($customerId) && hash_equals($order->customer_id, $customerId);
        }

        $token = $request->header(self::GUEST_HEADER);

        return $order->guest_token_hash !== null && is_string($token) && $token !== ''
            && hash_equals($order->guest_token_hash, WebOrder::hashToken($token));
    }
}
