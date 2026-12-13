<?php

namespace App\Domains\Purchasing\Shipments;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/purchasing/shipments/{shipment}: changes the sent fields; `order_ids` replaces the linked orders.
 */
final class UpdateShipmentController
{
    public function __invoke(ShipmentRequest $request, Shipment $shipment, Shipments $shipments, ShipmentData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $shipments->update($shipment, $request->fields());
        if ($request->has('order_ids')) {
            /** @var list<string> $orderIds */
            $orderIds = $request->validated('order_ids', []);
            $shipments->syncOrders($shipment, $orderIds);
        }
        $audit->record('purchasing.shipment_updated', $actor->id, ['shipment' => $shipment->number]);

        return new JsonResponse($data->detail($shipment->refresh()));
    }
}
