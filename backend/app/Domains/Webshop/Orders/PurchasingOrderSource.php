<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Orderpick\Shipments;
use App\Domains\Purchasing\CustomerOrders\CustomerOrderSource;

/**
 * Web orders for the purchasing side (Melding: TAK-0022, ADR 0128): the open quantity per article and the delivery
 * address, never prices or payment details.
 */
final class PurchasingOrderSource implements CustomerOrderSource
{
    public function find(string $orderId): ?array
    {
        $order = WebOrder::query()->select(['id', 'number', 'name', 'email', 'address', 'shipping_method', 'status'])->find($orderId);
        if ($order === null) {
            return null;
        }
        $lines = WebOrderLine::query()->where('web_order_id', $order->id)->orderBy('position')
            ->select(['id', 'article_id', 'code', 'name', 'qty', 'stock_per'])->get();
        $shipped = Shipments::shippedPerLine(array_values(array_map(static fn (WebOrderLine $line): string => $line->id, $lines->all())));
        $open = [];
        foreach ($lines as $line) {
            if ($line->article_id === null) {
                continue;
            }
            $units = max(0, $line->qty - ($shipped[$line->id] ?? 0)) * max(1, $line->stock_per);
            if ($units > 0) {
                $open[] = ['article_id' => $line->article_id, 'code' => $line->code, 'name' => $line->name, 'open_units' => $units];
            }
        }
        $address = $order->address;
        $text = static fn (string $key): string => trim((string) ($address[$key] ?? ''));
        $company = $text('company');
        $person = $text('name') !== '' ? $text('name') : $order->name;

        return [
            'id' => $order->id,
            'number' => $order->number,
            'name' => $order->name,
            'email' => $order->email,
            'pickup' => $order->shipping_method === 'ophalen',
            'cancelled' => $order->status === WebOrder::CANCELLED,
            'address' => [
                'name' => $company !== '' ? $company.' t.a.v. '.$person : $person,
                'street' => trim($text('street').' '.trim($text('house_number').' '.$text('addition'))),
                'postcode' => $text('postcode'),
                'city' => $text('city'),
                'country' => $text('country') !== '' ? mb_strtoupper($text('country')) : 'NL',
            ],
            'lines' => $open,
        ];
    }

    public function numbers(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $numbers = [];
        foreach (WebOrder::query()->whereIn('id', $orderIds)->select(['id', 'number'])->get() as $order) {
            $numbers[$order->id] = $order->number;
        }

        return $numbers;
    }
}
