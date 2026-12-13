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
        if ($found->status !== WebOrder::NEW) {
            return new JsonResponse(['message' => __('webshop.not_open_for_partial'), 'code' => 'not_open'], 409);
        }

        $allow = $request->boolean('allow');
        WebOrder::query()->whereKey($found->id)->update(['allow_partial' => $allow]);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_partial_changed', $actor->id, ['order' => $found->number, 'allow' => $allow]);
        $fresh = OrderData::find($found->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines)]);
    }
}
