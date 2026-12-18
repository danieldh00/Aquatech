<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderEditor;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Staff change an open order afterwards (TAK-0041): lines added, changed or removed in one call, the totals and the
 * reservation follow, and the updated confirmation can go to the customer.
 */
final class ChangeOrderController
{
    public function __invoke(ChangeOrderRequest $request, string $order, OrderEditor $editor, OrderConfirmations $confirmations): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $changed = $editor->change($order, $request->ops(), ['kind' => OrderEditor::STAFF, 'id' => $user->id, 'name' => $user->name]);
        if ($request->boolean('send_confirmation', true) && trim($changed->email) !== '') {
            $confirmations->send($changed->id, $changed->pay_status === 'betaald');
        }
        $fresh = OrderData::find($changed->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines)]);
    }
}
