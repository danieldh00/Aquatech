<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Wijzigen door klant toegestaan" of an open order (TAK-0041): staff lock an order for changes by the customer, or
 * allow them again (default allowed).
 */
final class UpdateOrderCustomerEditController
{
    public function __invoke(Request $request, string $order, AuditLog $audit): JsonResponse
    {
        $request->validate(['allow' => ['required', 'boolean']]);
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        $allow = $request->boolean('allow');
        WebOrder::query()->whereKey($found->id)->where('status', WebOrder::NEW)->update(['customer_edit_allowed' => $allow]);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_customer_edit_changed', $actor->id, ['order' => $found->number, 'allow' => $allow]);

        return new JsonResponse(['allow' => $allow]);
    }
}
