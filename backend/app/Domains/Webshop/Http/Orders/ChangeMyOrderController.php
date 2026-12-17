<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Orders\CustomerOrderChanges;
use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderBackorders;
use App\Domains\Webshop\Orders\OrderData;
use Illuminate\Http\JsonResponse;

/**
 * A customer changes an open order of the own account from Mijn account (TAK-0041, part 3): add, change quantity or
 * remove while the order is open and staff allowed it. On a paid order only adding and raising is possible; the editor turns
 * a raise into an added line with the difference (priced today), so the extra goes on an additional invoice. The company address gets a
 * notice and the order log shows "klant" as the actor (CustomerOrderChanges).
 */
final class ChangeMyOrderController
{
    public function __invoke(ChangeOrderRequest $request, string $order, CustomerOrderChanges $changes, ShopSessions $sessions): JsonResponse
    {
        $found = OrderData::find($order);
        $user = $sessions->userOf($request);
        if ($found === null || $user === null || $found->customer_id === null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        $changed = $changes->apply($found, $user, $request->ops());
        $fresh = OrderData::find($changed->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => [...OrderData::full($fresh, $fresh->lines), 'fulfilment' => app(OrderBackorders::class)->forOrder($fresh)]]);
    }
}
