<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\GuestAccounts;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Domains\Webshop\Orders\OrderAccess;
use App\Domains\Webshop\Orders\OrderData;
use Illuminate\Http\JsonResponse;

/**
 * A guest makes an account after a paid order (ADR 0091): name and e-mail address of the order, only a password
 * (GuestAccounts makes the account and links the order). Only a guest order with its own token; an order that already
 * has a customer is not a guest order any more.
 */
final class CreateGuestAccountController
{
    public function __invoke(GuestAccountRequest $request, string $order, GuestAccounts $accounts, ShopCustomers $customers): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null || $found->customer_id !== null || ! OrderAccess::allows($found, $request)) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        $made = $accounts->create($found, $request->string('password')->value(), ThrottleShopVisitors::visitorOf($request));
        if (! isset($made['user'])) {
            return new JsonResponse(['message' => $made['message'] ?? '', 'code' => $made['code'] ?? ''], $made['status']);
        }

        return new JsonResponse(['pending_verification' => $made['pending'] ?? false, 'session' => $made['session'] ?? null, 'account' => AccountData::of($made['user'], $customers)], 201);
    }
}
