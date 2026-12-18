<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Modules;
use App\Domains\Settings\SettingsText;
use App\Domains\Settings\Spam\SpamGuard;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPlacer;
use Illuminate\Http\JsonResponse;

/**
 * Places an order for the shop (ADR 0046). A guest order answers with its access token once; the shop keeps it in a
 * cookie and in the link of the order mail. Only its hash is stored. With an Idempotency-Key header a retry answers
 * 200 with the same order (ADR 0090). A guest order goes through SpamGuard (ADR 0121): a limit per visitor (per address
 * OrderPlacer::guardGuest already limits), and the honeypot, fill time and captcha the shop relays; a retry with the same
 * key is not counted again.
 */
final class PlaceOrderController
{
    public function __invoke(PlaceOrderRequest $request, OrderPlacer $placer, ShopSessions $sessions, ShopCustomers $customers, SpamGuard $spam, Modules $modules): JsonResponse
    {
        $input = $request->order();
        // With a shop session the customer comes from the session, never from the body (ADR 0048). A header that does
        // not open a session is refused rather than turned into a guest order. A customer order needs the session: a body
        // `customer_id` without it is refused (Melding: TAK-0203), so the shop client token alone never orders for a customer.
        if (! $request->hasHeader(ShopSessions::HEADER) && $input['customer_id'] !== null) {
            return new JsonResponse(['message' => __('webshop.session_required'), 'code' => 'shop_session_required'], 401);
        }
        if ($request->hasHeader(ShopSessions::HEADER)) {
            $user = $sessions->userOf($request);
            if ($user === null) {
                return new JsonResponse(['message' => __('webshop.session_required'), 'code' => 'shop_session_required'], 401);
            }
            $input['customer_id'] = $customers->ofUser($user->id)['id'] ?? null;
        } elseif (! $modules->isOn('webshop-gast')) {
            // Ordering as a guest is switched off (Beheer > Modules): only a signed-in customer can order.
            return new JsonResponse(['message' => SettingsText::get('module_off'), 'code' => 'module_off'], 409);
        } elseif ($request->idempotencyKey() === null || ! $placer->isReplay($request->idempotencyKey())) {
            $refusal = $spam->check($request, 'checkout', ThrottleShopVisitors::visitorOf($request), null, true, false);
            if ($refusal !== null) {
                return SpamGuard::response($refusal);
            }
        }
        $placed = $placer->place($input, $request->idempotencyKey());
        $order = OrderData::find($placed['order']->id);
        abort_if($order === null, 500);

        return new JsonResponse(['order' => OrderData::full($order, $order->lines), 'guest_token' => $placed['guest_token'], 'replayed' => $placed['replayed']], $placed['replayed'] ? 200 : 201);
    }
}
