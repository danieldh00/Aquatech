<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\CustomerOrders\DeliveryAddress;
use App\Domains\Purchasing\Parcels\Parcel;
use App\Domains\Purchasing\Parcels\SupplierLinks;
use App\Domains\Purchasing\PurchaseOrder;

/**
 * The customer order fields of a purchase order (Melding: TAK-0022, ADR 0128): delivery, mail to the supplier, the
 * parcels (Melding: TAK-0649) and the link of the supplier (TAK-0650). Part of every order in the API, for staff only.
 * Load `parcels` first.
 */
final class CustomerOrderData
{
    /**
     * @return array<string, mixed>
     */
    public static function of(PurchaseOrder $order, SupplierLinks $links): array
    {
        return [
            'web_order_id' => $order->web_order_id,
            'delivery' => $order->delivery_kind === '' ? null : [
                'kind' => $order->delivery_kind,
                'location_id' => $order->delivery_location_id,
                'address' => $order->delivery_to,
                'lines' => DeliveryAddress::lines($order->delivery_to),
            ],
            'parcels' => $order->web_order_id === null ? [] : $order->parcels->map(static fn (Parcel $parcel): array => $parcel->view())->values()->all(),
            'supplier_link' => $order->web_order_id === null ? null : $links->view($order),
            'mail_sent_at' => $order->mail_sent_at?->toIso8601String(),
            'mail_sent_to' => $order->mail_sent_to,
            'mail_error' => $order->mail_error,
        ];
    }
}
