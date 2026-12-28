<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\ManualOrders;
use App\Models\User;
use App\Support\Http\Idempotency;
use Illuminate\Http\JsonResponse;

/**
 * Confirms a sales order entered by hand (TAK-0040): a normal order VO-<year>-<number> on account that reserves the free
 * stock; what is short waits as backorder (`shortages`). With an `Idempotency-Key` a repeated request (a retry after a
 * lost answer) returns the first order instead of making a second one (Melding: TAK-0529).
 */
final class StoreManualOrderController
{
    public function __invoke(StoreManualOrderRequest $request, ManualOrders $orders): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $entry = $request->entry();
        $details = $request->details();

        return Idempotency::once($request, 'webshop.manual-orders.store', $user->id, hash('sha256', (string) json_encode([$entry, $details])), function () use ($entry, $details, $orders, $user): JsonResponse {
            $result = $orders->confirm($entry, $details, $user);

            return new JsonResponse(['id' => $result['order']->id, 'number' => $result['order']->number, 'shortages' => $result['shortages']], 201);
        });
    }
}
