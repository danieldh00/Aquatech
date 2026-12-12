<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPlacer;
use Illuminate\Http\JsonResponse;

/**
 * Places an order for the shop (ADR 0046). A guest order answers with its access token once; the shop keeps it in a
 * cookie and in the link of the order mail. Only its hash is stored. With an Idempotency-Key header a retry answers
 * 200 with the same order (ADR 0090).
 */
final class PlaceOrderController
{
    public function __invoke(PlaceOrderRequest $request, OrderPlacer $placer, ShopSessions $sessions, ShopCustomers $customers): JsonResponse
    {
        $input = $request->order();
        // With a shop session the customer comes from the session, never from the body (ADR 0048). A header that does
        // not open a session is refused rather than turned into a guest order.
        if ($request->hasHeader(ShopSessions::HEADER)) {
            $user = $sessions->userOf($request);
            if ($user === null) {
                return new JsonResponse(['message' => __('webshop.session_required'), 'code' => 'shop_session_required'], 401);
            }
            $input['customer_id'] = $customers->ofUser($user->id)['id'] ?? null;
        }
        $placed = $placer->place($input, $request->idempotencyKey());
        $order = OrderData::find($placed['order']->id);
        abort_if($order === null, 500);

        return new JsonResponse(['order' => OrderData::full($order, $order->lines), 'guest_token' => $placed['guest_token'], 'replayed' => $placed['replayed']], $placed['replayed'] ? 200 : 201);
    }
}
