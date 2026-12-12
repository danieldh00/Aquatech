<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Mijn bestellingen" of the signed-in shop account, newest first, at most 100 (ADR 0048). The customer comes from
 * the session, never from the request.
 */
final class ListMyOrdersController
{
    public function __invoke(Request $request, ShopCustomers $customers): JsonResponse
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);
        $customer = $customers->ofUser($user->id);
        if ($customer === null) {
            return new JsonResponse(['data' => []]);
        }
        $orders = WebOrder::query()
            ->select(WebOrder::LIST_COLUMNS)
            ->where('customer_id', $customer['id'])
            ->orderByDesc('created_at')
            ->orderByDesc('number')
            ->limit(100)
            ->get();

        return new JsonResponse(['data' => $orders->map(fn (WebOrder $order) => OrderData::summary($order))->values()]);
    }
}
