<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Http\JsonResponse;

/**
 * One purchase order with its lines.
 */
final class ShowOrderController
{
    public function __invoke(PurchaseOrder $order, OrderData $data): JsonResponse
    {
        return new JsonResponse($data->detail($order));
    }
}
