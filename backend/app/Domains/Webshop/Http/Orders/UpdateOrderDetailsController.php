<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderDetailsEditor;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Corrects the delivery address and contact details of an order that is not shipped yet; `stale` names what still carries
 * the old address (Melding: TAK-0544).
 */
final class UpdateOrderDetailsController
{
    public function __invoke(UpdateOrderDetailsRequest $request, string $order, OrderDetailsEditor $editor): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $stale = $editor->update($order, $request->details(), $actor);
        $fresh = OrderData::find($order);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines), 'stale' => $stale]);
    }
}
