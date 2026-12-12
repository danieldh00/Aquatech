<?php

namespace App\Domains\Orderpick;

use App\Models\User;

/**
 * Reading and writing shipments (ADR 0055): what each order line has shipped so far, the shipments of an order and a
 * new shipment with its lines.
 */
final class Shipments
{
    /**
     * Pieces shipped per order line.
     *
     * @param  list<string>  $lineIds
     * @return array<string, int>
     */
    public static function shippedPerLine(array $lineIds): array
    {
        $shipped = [];
        foreach (array_chunk(array_values(array_unique($lineIds)), 1000) as $chunk) {
            $rows = ShipmentLine::query()->whereIn('web_order_line_id', $chunk)->groupBy('web_order_line_id')
                ->select('web_order_line_id')->selectRaw('sum(qty) as qty')->toBase()->get();
            foreach ($rows as $row) {
                /** @var object{web_order_line_id: string, qty: int|string} $row */
                $shipped[$row->web_order_line_id] = (int) $row->qty;
            }
        }

        return $shipped;
    }

    /**
     * Number of shipments per order.
     *
     * @param  list<string>  $orderIds
     * @return array<string, int>
     */
    public static function countPerOrder(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }
        $counts = [];
        $rows = Shipment::query()->whereIn('web_order_id', $orderIds)->groupBy('web_order_id')
            ->select('web_order_id')->selectRaw('count(*) as shipments')->toBase()->get();
        foreach ($rows as $row) {
            /** @var object{web_order_id: string, shipments: int|string} $row */
            $counts[$row->web_order_id] = (int) $row->shipments;
        }

        return $counts;
    }

    /**
     * The shipments of an order, oldest first, with their lines (order line id and pieces), never the label itself.
     *
     * @return list<array<string, mixed>>
     */
    public static function ofOrder(string $orderId): array
    {
        $shipments = Shipment::query()->select(Shipment::COLUMNS)->where('web_order_id', $orderId)->orderBy('number')
            ->with(['lines' => fn ($query) => $query->select(['id', 'shipment_id', 'web_order_line_id', 'qty'])])->get();

        return array_values(array_map(self::data(...), $shipments->all()));
    }

    /**
     * Writes a new shipment with the picked pieces per order line.
     *
     * @param  array<string, int>  $pieces  order line id => pieces
     * @return array<string, mixed>
     */
    public static function create(PickOrder $order, int $number, array $pieces, User $actor): array
    {
        $shipment = Shipment::query()->create([
            'web_order_id' => $order->id,
            'number' => $number,
            'shipped_by' => $actor->id,
            'shipped_by_name' => mb_substr($actor->name, 0, 120),
            'carrier' => $order->shippingMethod,
        ]);
        foreach ($pieces as $lineId => $qty) {
            ShipmentLine::query()->create(['shipment_id' => $shipment->id, 'web_order_line_id' => $lineId, 'qty' => $qty]);
        }
        $shipment->load(['lines' => fn ($query) => $query->select(['id', 'shipment_id', 'web_order_line_id', 'qty'])]);

        return self::data($shipment);
    }

    /**
     * @return array<string, mixed>
     */
    public static function data(Shipment $shipment): array
    {
        return [
            'id' => $shipment->id,
            'number' => $shipment->number,
            'shipped_at' => $shipment->created_at?->toIso8601String(),
            'shipped_by_name' => $shipment->shipped_by_name,
            'carrier' => $shipment->carrier,
            'tracking_code' => $shipment->tracking_code,
            'has_label' => $shipment->label_at !== null,
            'lines' => array_values(array_map(static fn (ShipmentLine $line): array => ['line_id' => $line->web_order_line_id, 'qty' => $line->qty], $shipment->lines->all())),
        ];
    }
}
