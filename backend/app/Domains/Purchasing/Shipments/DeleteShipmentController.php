<?php

namespace App\Domains\Purchasing\Shipments;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DELETE /api/purchasing/shipments/{shipment}: removes a planned or cancelled shipment.
 */
final class DeleteShipmentController
{
    public function __invoke(Request $request, Shipment $shipment, Shipments $shipments, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $shipments->delete($shipment);
        $audit->record('purchasing.shipment_deleted', $actor->id, ['shipment' => $shipment->number]);

        return new JsonResponse(['deleted' => true]);
    }
}
