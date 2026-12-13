<?php

namespace App\Domains\Purchasing\Shipments;

use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/orders/{order}/shipments: the shipments an order hangs on and the expected delivery date of the
 * latest one, so the order screen can show when the goods arrive.
 */
final class OrderShipmentsController
{
    public function __invoke(PurchaseOrder $order, ShipmentData $data, ShipmentSchedule $schedule): JsonResponse
    {
        $ids = ShipmentOrder::query()->where('order_id', $order->id)->pluck('shipment_id')->all();
        $shipments = Shipment::query()->whereIn('id', $ids)->orderBy('number')->get();
        $deliveries = [];
        foreach ($shipments as $shipment) {
            $delivery = $shipment->status === Shipment::CANCELLED ? null : $schedule->dates($shipment)['delivery_on'];
            if ($delivery !== null) {
                $deliveries[] = $delivery;
            }
        }
        $rows = $shipments->map(fn (Shipment $shipment): array => $data->summary($shipment))->all();

        return new JsonResponse(['shipments' => $rows, 'expected_delivery_on' => $deliveries === [] ? null : max($deliveries)]);
    }
}
