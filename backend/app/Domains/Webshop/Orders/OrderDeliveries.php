<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Orderpick\Shipments;
use App\Domains\Purchasing\Parcels\CustomerDeliveries;
use App\Domains\Webshop\SalesShipments\SalesShipment;

/**
 * The block "Levering" of the order page (Melding: TAK-0649): the supplier deliveries as the customer may see them, with the
 * lines of the order itself, and how far our own shipment is when the goods come to us first.
 */
final class OrderDeliveries
{
    public function __construct(private readonly CustomerDeliveries $deliveries) {}

    /**
     * @return list<array{steps: list<string>, reached: int, expected_on: string|null, window: string, today: bool, sent: bool, pickup: bool, credit: string, lines: list<array{code: string, name: string, unit: string, qty: int}>}>
     */
    public function of(WebOrder $order): array
    {
        if ($order->status === WebOrder::CANCELLED) {
            return [];
        }
        $lines = $order->lines->all();
        $shipped = Shipments::shippedPerLine(array_values(array_map(static fn (WebOrderLine $line): string => $line->id, $lines)));
        $sent = [];
        foreach ($lines as $line) {
            if ($line->article_id !== null) {
                $sent[$line->article_id] = ($sent[$line->article_id] ?? true) && ($order->status === WebOrder::SHIPPED || ($shipped[$line->id] ?? 0) >= $line->qty);
            }
        }
        $own = SalesShipment::query()->select(['id', 'status', 'delivered_at'])->where('web_order_id', $order->id)->where('status', '!=', SalesShipment::CANCELLED)->get();
        $deliveredAt = $own->isNotEmpty() && $own->every(static fn (SalesShipment $shipment): bool => $shipment->status === SalesShipment::DELIVERED)
            ? $own->sortByDesc('delivered_at')->first()?->delivered_at : null;
        $result = [];
        foreach ($this->deliveries->of($order->id, ['ordered' => array_keys($sent), 'sent' => array_keys(array_filter($sent)), 'delivered_at' => $deliveredAt]) as $delivery) {
            $articles = array_flip($delivery['articles']);
            unset($delivery['articles']);
            $rows = [];
            foreach ($lines as $line) {
                if ($line->article_id !== null && isset($articles[$line->article_id])) {
                    $rows[] = ['code' => $line->code, 'name' => $line->name, 'unit' => (string) $line->unit, 'qty' => $line->qty];
                }
            }
            $result[] = [...$delivery, 'lines' => $rows];
        }

        return $result;
    }
}
