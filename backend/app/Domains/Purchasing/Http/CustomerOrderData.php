<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\CustomerOrders\DeliveryAddress;
use App\Domains\Purchasing\PurchaseOrder;

/**
 * The customer order fields of a purchase order (Melding: TAK-0022, ADR 0128): delivery, mail to the supplier and the
 * tracking code. Part of every order in the API; empty for an ordinary order.
 */
final class CustomerOrderData
{
    /**
     * @return array<string, mixed>
     */
    public static function of(PurchaseOrder $order): array
    {
        return [
            'web_order_id' => $order->web_order_id,
            'delivery' => $order->web_order_id === null ? null : [
                'kind' => $order->delivery_kind,
                'address' => $order->delivery_to,
                'lines' => DeliveryAddress::lines($order->delivery_to),
            ],
            'tracking_code' => $order->tracking_code,
            // Only for the code that stands now: after a change the customer has not had the new one yet.
            'tracking_mailed_at' => $order->tracking_code !== '' && $order->tracking_code === $order->tracking_mailed_code ? $order->tracking_mailed_at?->toIso8601String() : null,
            'mail_sent_at' => $order->mail_sent_at?->toIso8601String(),
            'mail_sent_to' => $order->mail_sent_to,
            'mail_error' => $order->mail_error,
        ];
    }
}
