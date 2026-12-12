<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\AccountData;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in shop account (ADR 0048): the shop calls this per page to know who is there.
 */
final class ShowAccountController
{
    public function __invoke(Request $request, ShopCustomers $customers): JsonResponse
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);

        return new JsonResponse(['account' => AccountData::of($user, $customers)]);
    }
}
