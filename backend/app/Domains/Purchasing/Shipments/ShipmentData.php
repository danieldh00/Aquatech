<?php

namespace App\Domains\Purchasing\Shipments;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrders;
use App\Domains\Suppliers\Supplier;

/**
 * Turns shipments into the explicit fields the API returns (never a whole model).
 */
final class ShipmentData
{
    public function __construct(private readonly ShipmentSchedule $schedule, private readonly TransportOrders $transport, private readonly ShipmentTiming $timing) {}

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
        $deviation = $this->timing->deviationDays($shipment);

        return [
            ...$this->summary($shipment),
            'orders' => $orders->map(fn (PurchaseOrder $order): array => [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'supplier_id' => $order->supplier_id,
                'supplier_name' => $suppliers[$order->supplier_id] ?? '',
                'expected_on' => $order->expected_on?->toDateString(),
                'deviation_days' => $this->timing->orderDeviationDays($shipment, $order->expected_on),
            ])->all(),
            'transport_orders' => $this->transportOrders($shipment),
            'freight' => $this->transport->summary($shipment),
            'deviation_days' => $deviation,
            'deviation_flagged' => $this->timing->flagged($deviation),
            'route_average' => $this->timing->routeAverage($shipment),
            'documents' => ShipmentDocument::query()->select(ShipmentDocument::COLUMNS)->where('shipment_id', $shipment->id)->orderBy('created_at')->get()->map(static fn (ShipmentDocument $document): array => [
                'id' => $document->id, 'name' => $document->name, 'size' => $document->size, 'with_transport_order' => $document->with_transport_order,
            ])->all(),
            'legs' => ShipmentLeg::query()->where('shipment_id', $shipment->id)->orderBy('position')->get()->map(static fn (ShipmentLeg $leg): array => [
                'load_port' => $leg->load_port, 'discharge_port' => $leg->discharge_port, 'vessel' => $leg->vessel, 'vessel_imo' => $leg->vessel_imo,
                'departure_on' => $leg->departure_on?->toDateString(), 'arrival_on' => $leg->arrival_on?->toDateString(),
                'ais_eta_at' => $leg->ais_eta_at?->toIso8601String(), 'ais_destination' => $leg->ais_destination, 'ais_seen_at' => $leg->ais_seen_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * The transport orders of a shipment with the name of the carrier.
     *
     * @return list<array<string, mixed>>
     */
    private function transportOrders(Shipment $shipment): array
    {
        $orders = TransportOrder::query()->where('shipment_id', $shipment->id)->orderBy('number')->get();
        $carriers = Supplier::query()->whereIn('id', $orders->pluck('supplier_id')->all())->pluck('name', 'id');

        $rows = [];
        foreach ($orders as $order) {
            $rows[] = [
                'id' => $order->id,
                'number' => $order->number,
                'status' => $order->status,
                'supplier_id' => $order->supplier_id,
                'supplier_name' => $carriers[$order->supplier_id] ?? '',
                'service' => $order->service,
                'amount_cents' => $order->amount_cents,
                'invoiced_cents' => $order->invoiced_cents,
                'pickup_location' => $order->pickup_location,
                'pickup_times' => $order->pickup_times,
                'delivery_to' => $order->delivery_to,
                'delivery_times' => $order->delivery_times,
                'notes' => $order->notes,
                'mail_sent_at' => $order->mail_sent_at?->toIso8601String(),
                'mail_sent_to' => $order->mail_sent_to,
                'mail_error' => $order->mail_error,
                'carrier_booked' => $order->bookedAtCarrier(),
                'carrier_cancellable' => $order->cancellableAtCarrier(),
            ];
        }

        return $rows;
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
            'ais_eta_on' => $shipment->ais_eta_on?->toDateString(),
            'ais_seen_at' => $shipment->ais_seen_at?->toIso8601String(),
            'arrival_on_actual' => $shipment->arrival_on?->toDateString(),
            'handling_days' => $shipment->handling_days,
            'free_time_days' => $shipment->free_time_days,
            'notes' => $shipment->notes,
            'schedule' => $this->schedule->dates($shipment),
        ];
    }
}
