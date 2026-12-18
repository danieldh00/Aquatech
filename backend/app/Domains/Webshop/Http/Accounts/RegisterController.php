<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\ShopRegistration;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use Illuminate\Http\JsonResponse;

/**
 * Registers a shop account: a user with the role klant and a linked customer (ADR 0048). When the shop can mail, the
 * address has to be confirmed first (no session yet, `pending_verification`); otherwise the account is signed in at
 * once, as in the old shop before go-live. An address that already has an account gets 409, as in the old shop; a
 * customer staff made with the same address gets its own set-password mail instead (409 `customer_invited`, TAK-0152).
 * SpamGuard (ADR 0121) adds a limit per address and checks the honeypot, fill time and captcha the shop relays. The work
 * itself is ShopRegistration, shared with the shop forms Laravel handles (Melding: TAK-0181).
 */
final class RegisterController
{
    public function __invoke(RegisterRequest $request, ShopRegistration $registration, ShopCustomers $customers): JsonResponse
    {
        $outcome = $registration->register($request->account(), ThrottleShopVisitors::visitorOf($request), $request);
        if (! isset($outcome['user'])) {
            $code = $outcome['code'] ?? '';
            // A SpamGuard refusal keeps its own shape (SpamGuard::response): error, code and message.
            $body = ($outcome['spam'] ?? false) ? ['error' => $code, 'code' => $code, 'message' => $outcome['message'] ?? ''] : ['message' => $outcome['message'] ?? '', 'code' => $code];

            return new JsonResponse($body, $outcome['status']);
        }

        return new JsonResponse(['pending_verification' => $outcome['pending'] ?? false, 'session' => $outcome['session'] ?? null, 'account' => AccountData::of($outcome['user'], $customers)], 201);
    }
}
