<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\ShopSessions;
use Illuminate\Http\Request;

/**
 * Which order the shop may see on behalf of its visitor (ADR 0046): the order of the customer of the shop session (header
 * X-Shop-Session, ADR 0048), or a guest order with its token (header X-Guest-Token). A customer order is never opened by
 * naming the customer (Melding: TAK-0203): a wrong or missing session gets 404, never another customer's order.
 */
final class OrderAccess
{
    public const string GUEST_HEADER = 'X-Guest-Token';

    public static function allows(WebOrder $order, Request $request): bool
    {
        if ($order->customer_id !== null) {
            // Only the customer of the shop session counts (ADR 0048).
            $user = app(ShopSessions::class)->userOf($request);
            $customerId = $user === null ? null : (app(ShopCustomers::class)->ofUser($user->id)['id'] ?? null);

            return is_string($customerId) && hash_equals($order->customer_id, $customerId);
        }

        $token = $request->header(self::GUEST_HEADER);

        return $order->guest_token_hash !== null && is_string($token) && $token !== ''
            && hash_equals($order->guest_token_hash, WebOrder::hashToken($token));
    }
}
