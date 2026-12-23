<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/webshop/orders/{order}/returns: an employee enters a return, for every customer type and without a period.
 */
final class EnterReturnController
{
    public function __invoke(RequestReturnRequest $request, string $order, Returns $returns): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('retouren.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        /** @var User $actor */
        $actor = $request->user();
        $return = $returns->enter($found, $request->wanted(), $request->string('reason')->toString(), $request->string('note')->toString(), $actor);

        return new JsonResponse(['return' => ReturnData::forStaff($return)], 201);
    }
}
