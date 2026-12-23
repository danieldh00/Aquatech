<?php

namespace App\Domains\Webshop\Http\Accounts;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\PasswordTokens;
use App\Domains\Klanten\ShopCustomers;
use App\Domains\Webshop\Accounts\AccountLimit;
use App\Domains\Webshop\Accounts\AccountLinks;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Domains\Webshop\Http\ThrottleShopVisitors;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;

/**
 * A new password with the link from the mail (ADR 0048). The link went to the address, so that address counts as
 * confirmed. Every shop session and "Ingelogd blijven" of the app end. Same answer for every failure.
 */
final class ResetPasswordController
{
    public function __invoke(ResetPasswordRequest $request, ShopSessions $sessions, ShopCustomers $customers, AuditLog $audit): JsonResponse
    {
        if (AccountLimit::exceeded('shop-recovery:'.ThrottleShopVisitors::visitorOf($request), 10, 3600)) {
            return AccountLimit::refused();
        }
        // Every answer takes equally long, so the time never tells whether an address has an account (Melding: TAK-0436).
        $status = (new Timebox)->call(function () use ($request, $sessions, $customers, $audit): mixed {
            // Only customer accounts, like the request for a link: staff reset their password in the app.
            $user = User::query()->select(['id', 'role_id', 'disabled_at'])->where('email', $request->email())->first();
            $refused = $user === null || $user->isDisabled() || ! $customers->isCustomerAccount($user);

            return $refused ? Password::INVALID_TOKEN : Password::broker('users')->reset(
                ['email' => $request->email(), 'token' => $request->token(), 'password' => $request->password()],
                static function (User $user, string $password) use ($sessions, $audit): void {
                    $user->forceFill([
                        'password' => $password,
                        'must_change_password' => false,
                        'email_verified_at' => $user->email_verified_at ?? now(),
                        'remember_token' => Str::random(60),
                    ])->save();
                    $sessions->endAll($user->id);
                    PasswordTokens::forget($user->email);
                    $audit->record('webshop.password_reset', $user->id, []);
                },
            );
        }, AccountLinks::RESET_MICROSECONDS);
        if ($status !== Password::PASSWORD_RESET) {
            return new JsonResponse(['message' => __('webshop.reset_invalid'), 'code' => 'reset_invalid'], 422);
        }

        return new JsonResponse(['message' => __('webshop.reset_done')]);
    }
}
