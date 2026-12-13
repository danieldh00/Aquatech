<?php

namespace App\Domains\Purchasing\Shipments;

use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/shipments/{shipment}: one shipment with its calculated dates and its orders.
 */
final class ShowShipmentController
{
    public function __invoke(Shipment $shipment, ShipmentData $data): JsonResponse
    {
        return new JsonResponse($data->detail($shipment));
    }
}
