<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\Returns\WebReturn;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/orders/{order}/returns: the returns of an order and what staff can still enter a return for.
 */
final class EnterableReturnController
{
    public function __invoke(string $order, Returns $returns): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('retouren.order_not_found'), 'code' => 'order_not_found'], 404);
        }

        return new JsonResponse([
            'lines' => $returns->enterable($found),
            'reasons' => WebReturn::REASONS,
            'returns' => ReturnData::ofOrderForStaff($found->id),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
