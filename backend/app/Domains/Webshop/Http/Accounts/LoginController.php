<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\DummyHash;
use App\Domains\Auth\PasswordRehash;
use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\AccountData;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Signs a shop account in (ADR 0048) and gives the shop a session token. Same answer for an unknown address, a wrong
 * password and a disabled account, after the same hash check. An account with 2FA signs in through the app, and so does
 * an account whose mandatory 2FA is not set up yet (right `beheer`, Melding: TAK-0310); an account whose address is not confirmed (while the shop can mail) gets a new link instead of a session.
 */
final class LoginController
{
    /** Failed sign-ins per account in a quarter of an hour, as in the old shop. */
    public const int MAX_FAILURES = 10;

    public function __invoke(LoginRequest $request, ShopSessions $sessions, ShopCustomers $customers, AccountLinks $links, AuditLog $audit): JsonResponse
    {
        $email = $request->email();
        $failures = 'shop-login-failures:'.hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($failures, self::MAX_FAILURES)) {
            $audit->record('webshop.login_blocked', null, []);

            return AccountLimit::refused('webshop.login_blocked');
        }

        // Full row on purpose (exception to "no SELECT *" as in Fortify's own lookup): password hash and 2FA state.
        $user = User::query()->where('email', $email)->first();
        $valid = Hash::check($request->password(), $user === null ? DummyHash::value() : $user->password);
        if ($user === null || ! $valid || $user->isDisabled()) {
            RateLimiter::hit($failures, 15 * 60);
            $audit->record('webshop.login_failed', $user?->id, []);

            return new JsonResponse(['message' => __('webshop.login_failed'), 'code' => 'login_failed'], 401);
        }
        RateLimiter::clear($failures);
        // A password taken over from the old app (ADR 0085) gets a hash of this app now.
        PasswordRehash::ifNeeded($user, $request->password());

        if ($user->two_factor_confirmed_at !== null || RequireConfirmedTwoFactor::isMissingFor($user)) {
            $reason = $user->two_factor_confirmed_at !== null ? 'two_factor' : 'two_factor_missing';
            $audit->record('webshop.login_refused', $user->id, ['reason' => $reason]);

            return new JsonResponse(['message' => __('webshop.login_two_factor'), 'code' => 'two_factor'], 403);
        }
        if ($user->email_verified_at === null && $customers->isCustomerAccount($user) && $links->verificationRequired()) {
            $audit->record('webshop.login_refused', $user->id, ['reason' => 'email_unverified']);
            if (! AccountLimit::exceeded('shop-verify-mail:'.$user->id, 5, 3600)) {
                $links->sendVerification($user);
            }

            return new JsonResponse(['message' => __('webshop.email_unverified'), 'code' => 'email_unverified'], 403);
        }

        $token = $sessions->start($user);
        $audit->record('webshop.logged_in', $user->id, []);

        return new JsonResponse(['session' => $token, 'account' => AccountData::of($user, $customers)]);
    }
}
