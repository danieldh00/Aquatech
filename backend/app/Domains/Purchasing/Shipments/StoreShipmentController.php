<?php

namespace App\Domains\Purchasing\Shipments;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/purchasing/shipments: makes a shipment, optionally linked to purchase orders (`order_ids`).
 */
final class StoreShipmentController
{
    public function __invoke(ShipmentRequest $request, Shipments $shipments, ShipmentData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        /** @var list<string> $orderIds */
        $orderIds = $request->validated('order_ids', []);
        $shipment = $shipments->create($request->fields(), $orderIds, $actor->id);
        $audit->record('purchasing.shipment_created', $actor->id, ['shipment' => $shipment->number]);

        return new JsonResponse($data->detail($shipment), 201);
    }
}
