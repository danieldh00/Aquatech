<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use Illuminate\Http\JsonResponse;

/**
 * The customer asks a return through the shop (within 14 days after the last shipment, only shipped pieces).
 */
final class RequestReturnController
{
    public function __invoke(RequestReturnRequest $request, string $order, Returns $returns): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('retouren.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        $return = $returns->request($found, $request->wanted(), $request->string('reason')->toString(), $request->string('note')->toString());

        return new JsonResponse(['return' => ReturnData::of($return)], 201);
    }
}
