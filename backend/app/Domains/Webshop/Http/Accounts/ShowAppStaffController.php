<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\ShopCustomers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Whether the visitor is signed in to the app (the Laravel session cookie, which the shop forwards) as staff: the shop
 * then shows the button "Naar het beheer" even without a shop session. Says nothing else about the account. It also says yes for a half-signed-in staff session (2FA setup or password change pending); it only toggles a button and the target page enforces those gates.
 */
final class ShowAppStaffController
{
    public function __invoke(Request $request, ShopCustomers $customers): JsonResponse
    {
        $user = Auth::guard('web')->user();

        return new JsonResponse(['staff' => $user !== null && ! $customers->isCustomerAccount($user)]);
    }
}
