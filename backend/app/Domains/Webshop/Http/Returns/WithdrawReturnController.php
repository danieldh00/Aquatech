<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The customer withdraws a return that is still asked.
 */
final class WithdrawReturnController
{
    public function __invoke(Request $request, string $order, string $return, Returns $returns): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('retouren.order_not_found'), 'code' => 'order_not_found'], 404);
        }

        return new JsonResponse(['return' => ReturnData::of($returns->withdraw($found, $return))]);
    }
}
