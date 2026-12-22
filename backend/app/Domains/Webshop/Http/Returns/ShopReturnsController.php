<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use App\Domains\Webshop\Returns\WebReturn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * For the shop: can this order go back (period, pieces per line) and its returns so far. Only for its own customer or
 * with its guest token; anything else is 404. A business order shows nothing about returns (Melding: TAK-0370).
 */
final class ShopReturnsController
{
    public function __invoke(Request $request, string $order, Returns $returns): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('retouren.order_not_found'), 'code' => 'order_not_found'], 404);
        }

        return new JsonResponse([
            'eligibility' => $returns->eligibility($found),
            'reasons' => WebReturn::REASONS,
            'returns' => Returns::selfService($found) ? ReturnData::ofOrder($found->id) : [],
        ]);
    }
}
