<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/orders/{order}/timeline: dates, milestone and logbook of a purchase order (Melding: TAK-0036).
 */
final class ShowOrderTimelineController
{
    public function __invoke(PurchaseOrder $order, TimelineData $data): JsonResponse
    {
        return new JsonResponse($data->of($order));
    }
}
