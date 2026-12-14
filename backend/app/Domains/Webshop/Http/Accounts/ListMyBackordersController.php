<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Orders\OrderBackorders;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Openstaande backorders" of the signed-in shop account: the open backorder lines over all own orders (TAK-0046).
 * The customer comes from the session, never from the request.
 */
final class ListMyBackordersController
{
    public function __invoke(Request $request, ShopCustomers $customers, OrderBackorders $backorders): JsonResponse
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);
        $customerId = $customers->ofUser($user->id)['id'] ?? null;

        return new JsonResponse(['data' => $customerId === null ? [] : $backorders->openLinesOf($customerId)], 200, ['Cache-Control' => 'no-store']);
    }
}
