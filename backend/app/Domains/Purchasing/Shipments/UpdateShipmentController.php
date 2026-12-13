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
        /** @var list<string>|null $orderIds */
        $orderIds = $request->has('order_ids') ? $request->validated('order_ids', []) : null;
        $shipments->updateWithOrders($shipment, $request->fields(), $orderIds);
        $audit->record('purchasing.shipment_updated', $actor->id, ['shipment' => $shipment->number]);

        return new JsonResponse($data->detail($shipment->refresh()));
    }
}
