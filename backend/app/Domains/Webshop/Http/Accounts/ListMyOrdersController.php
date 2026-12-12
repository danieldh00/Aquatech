<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Orders\CustomerOrderPage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Mijn bestellingen" of the signed-in shop account, newest first, a page at a time (ADR 0048, ADR 0090). The customer
 * comes from the session, never from the request.
 */
final class ListMyOrdersController
{
    public function __invoke(Request $request, ShopCustomers $customers): JsonResponse
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);
        $customer = $customers->ofUser($user->id);

        return CustomerOrderPage::respond($customer['id'] ?? null, $request);
    }
}
