<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Spam\SpamGuard;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\BusinessRequestNotice;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * A signed-in private customer asks for a business account from "Mijn account" (ADR 0092). The details are kept on the
 * customer and an administrator approves them; until then prices stay private. An account that is already business
 * (or has no customer) gets 409.
 */
final class BusinessRequestController
{
    public function __invoke(BusinessRequestRequest $request, ShopCustomers $customers, AuditLog $audit, BusinessRequestNotice $notice, SpamGuard $spam): JsonResponse
    {
        $user = $request->attributes->get('shop_user');
        abort_unless($user instanceof User, 401);
        // Same bot checks as the registration: limit per visitor and address, honeypot, fill time. The Node shop checks its own captcha.
        $refusal = $spam->check($request, 'business_request', ThrottleShopVisitors::visitorOf($request), $user->email, true, false);
        if ($refusal !== null) {
            return SpamGuard::response($refusal);
        }

        $business = $request->business();
        if (! $customers->requestBusiness($user->id, $business)) {
            return new JsonResponse(['message' => __('webshop.business_already'), 'code' => 'business_not_possible'], 409);
        }
        $audit->record('webshop.business_requested', $user->id, []);
        $notice->send($business['company_name'], $user->name, $user->email, $business['kvk_number'], $business['vat_number']);

        return new JsonResponse(['account' => AccountData::of($user, $customers)]);
    }
}
