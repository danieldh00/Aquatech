<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Deellevering toestaan" of a new order (Melding: TAK-0023): on = the picker may leave lines on backorder and ship the
 * rest, off = the order is shipped in one go or not at all.
 */
final class UpdateOrderPartialController
{
    public function __invoke(Request $request, string $order, AuditLog $audit): JsonResponse
    {
        $request->validate(['allow' => ['required', 'boolean']]);
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        $allow = $request->boolean('allow');
        // Conditional on the status so an order shipped in the meantime keeps its flag.
        $changed = WebOrder::query()->whereKey($found->id)->where('status', WebOrder::NEW)->update(['allow_partial' => $allow]);
        if ($changed === 0) {
            return new JsonResponse(['message' => __('webshop.not_open_for_partial'), 'code' => 'not_open'], 409);
        }
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_partial_changed', $actor->id, ['order' => $found->number, 'allow' => $allow]);
        $fresh = OrderData::find($found->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines)]);
    }
}
