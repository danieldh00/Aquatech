<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Settings\Spam\SpamGuard;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Wachtwoord vergeten" in the shop (ADR 0048). Always the same answer, so the route does not reveal which addresses
 * have an account; too many requests for one address are dropped silently. 503 when the shop cannot mail. SpamGuard
 * (ADR 0121) checks the honeypot, fill time and captcha the shop relays (no limit per address there: that one is silent here).
 */
final class ForgotPasswordController
{
    public function __invoke(Request $request, AccountLinks $links, ShopCustomers $customers, AuditLog $audit, SpamGuard $spam): JsonResponse
    {
        if (AccountLimit::exceeded('shop-recovery:'.ThrottleShopVisitors::visitorOf($request), 10, 3600)) {
            return AccountLimit::refused();
        }
        $email = Str::lower(trim((string) $request->string('email')));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            throw ValidationException::withMessages(['email' => [__('validation.email', ['attribute' => 'e-mailadres'])]]);
        }
        $refusal = $spam->check($request, 'forgot_password', ThrottleShopVisitors::visitorOf($request), null, true, false);
        if ($refusal !== null) {
            return SpamGuard::response($refusal);
        }
        if (! $links->canMail()) {
            return new JsonResponse(['message' => __('webshop.reset_unavailable'), 'code' => 'mail_unavailable'], 503);
        }

        if (! AccountLimit::exceeded('shop-recovery-address:'.hash('sha256', $email), 5, 3600)) {
            $user = User::query()->select(['id', 'name', 'email', 'role_id', 'disabled_at'])->where('email', $email)->first();
            // Only customer accounts: staff recover their password in the app (with 2FA), never through the shop.
            if ($user !== null && ! $user->isDisabled() && $customers->isCustomerAccount($user) && $links->sendReset($user)) {
                $audit->record('webshop.password_reset_requested', $user->id, []);
            }
        }

        return new JsonResponse(['message' => __('webshop.reset_sent')]);
    }
}
