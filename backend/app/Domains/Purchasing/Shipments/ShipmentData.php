<?php

namespace App\Domains\Purchasing\Shipments;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Suppliers\Supplier;

/**
 * Turns shipments into the explicit fields the API returns (never a whole model).
 */
final class ShipmentData
{
    public function __construct(private readonly ShipmentSchedule $schedule) {}

    /**
     * One shipment with its calculated dates and its orders.
     *
     * @return array<string, mixed>
     */
    public function detail(Shipment $shipment): array
    {
        $orderIds = ShipmentOrder::query()->where('shipment_id', $shipment->id)->pluck('order_id')->all();
        $orders = PurchaseOrder::query()->whereIn('id', $orderIds)->orderBy('number')->get();
        $suppliers = Supplier::query()->whereIn('id', $orders->pluck('supplier_id')->all())->pluck('name', 'id');

        return [
            ...$this->summary($shipment),
            'orders' => $orders->map(fn (PurchaseOrder $order): array => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'supplier_id' => $order->supplier_id,
                'supplier_name' => $suppliers[$order->supplier_id] ?? '',
                'expected_on' => $order->expected_on?->toDateString(),
            ])->all(),
        ];
    }

    /**
     * The fields of a list row.
     *
     * @return array<string, mixed>
     */
    public function summary(Shipment $shipment): array
    {
        return [
            'id' => $shipment->id,
            'number' => $shipment->number,
            'status' => $shipment->status,
            'transport_type' => $shipment->transport_type,
            'container_number' => $shipment->container_number,
            'bill_of_lading' => $shipment->bill_of_lading,
            'shipping_line' => $shipment->shipping_line,
            'vessel' => $shipment->vessel,
            'vessel_imo' => $shipment->vessel_imo,
            'load_port' => $shipment->load_port,
            'discharge_port' => $shipment->discharge_port,
            'tracking_url' => $shipment->tracking_url,
            'product_type' => $shipment->product_type,
            'expected_weight_kg' => $shipment->expected_weight_kg,
            'production_start_on' => $shipment->production_start_on?->toDateString(),
            'production_days' => $shipment->production_days,
            'ready_on_manual' => $shipment->ready_on?->toDateString(),
            'departure_on_manual' => $shipment->departure_on?->toDateString(),
            'transit_days' => $shipment->transit_days,
            'eta_on_manual' => $shipment->eta_on?->toDateString(),
            'arrival_on_actual' => $shipment->arrival_on?->toDateString(),
            'handling_days' => $shipment->handling_days,
            'free_time_days' => $shipment->free_time_days,
            'notes' => $shipment->notes,
            'schedule' => $this->schedule->dates($shipment),
        ];
    }
}
