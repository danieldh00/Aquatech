<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\ShopCustomers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Whether the visitor is signed in to the app (the Laravel session cookie, which the shop forwards) as staff: the shop
 * then shows the button "Naar het beheer" even without a shop session. Says nothing else about the account.
 */
final class ShowAppStaffController
{
    public function __invoke(Request $request, ShopCustomers $customers): JsonResponse
    {
        $user = Auth::guard('web')->user();

        return new JsonResponse(['staff' => $user !== null && ! $customers->isCustomerAccount($user)]);
    }
}
