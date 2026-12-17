<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Spam\SpamGuard;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Accounts\BusinessRequestNotice;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Domains\Webshop\Insights\ShopFunnel;
use Illuminate\Http\JsonResponse;

/**
 * Registers a shop account: a user with the role klant and a linked customer (ADR 0048). When the shop can mail, the
 * address has to be confirmed first (no session yet, `pending_verification`); otherwise the account is signed in at
 * once, as in the old shop before go-live. An address that already has an account gets 409, as in the old shop; a
 * customer staff made with the same address gets its own set-password mail instead (409 `customer_invited`, TAK-0152).
 * SpamGuard (ADR 0121) adds a limit per address and checks the honeypot, fill time and captcha the shop relays.
 */
final class RegisterController
{
    public function __invoke(RegisterRequest $request, ShopCustomers $customers, ShopSessions $sessions, AccountLinks $links, AuditLog $audit, SpamGuard $spam, ShopFunnel $funnel, BusinessRequestNotice $notice): JsonResponse
    {
        if (AccountLimit::exceeded('shop-register:'.ThrottleShopVisitors::visitorOf($request), 5, 3600)) {
            return AccountLimit::refused();
        }
        $input = $request->account();
        $refusal = $spam->check($request, 'register', ThrottleShopVisitors::visitorOf($request), $input['email'], true, false);
        if ($refusal !== null) {
            return SpamGuard::response($refusal);
        }
        $pending = $links->verificationRequired();
        $user = $customers->register($input, ! $pending);
        if (is_string($user)) {
            return new JsonResponse(['message' => __('webshop.'.$user), 'code' => $user], 409);
        }
        $funnel->count('signup');
        $audit->record('webshop.registered', $user->id, ['business_requested' => $input['company_name'] !== null]);
        if ($input['company_name'] !== null) {
            $notice->send($input['company_name'], $input['name'], $input['email'], $input['kvk_number'], $input['vat_number']);
        }

        if ($pending) {
            $links->sendVerification($user);

            return new JsonResponse(['pending_verification' => true, 'session' => null, 'account' => AccountData::of($user, $customers)], 201);
        }

        return new JsonResponse(['pending_verification' => false, 'session' => $sessions->start($user), 'account' => AccountData::of($user, $customers)], 201);
    }
}
