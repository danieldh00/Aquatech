<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderRemainder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Drops the rest of a partly shipped order (OrderRemainder): the order ends with what was delivered.
 */
final class DropRemainderController
{
    public function __invoke(Request $request, string $order, OrderRemainder $remainder): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $remainder->drop($order, $actor);
        $fresh = OrderData::find($order);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines), ...$result]);
    }
}
