<?php

namespace App\Domains\Account;

use App\Models\User;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Throwable;

/**
 * Checks a current code of the authenticator app of a user. Fortify's provider refuses a code that was used before.
 */
final class AuthenticatorCode
{
    public function __construct(private readonly TwoFactorAuthenticationProvider $provider) {}

    public function isValid(User $user, string $code): bool
    {
        try {
            $secret = $user->two_factor_secret === null ? null : decrypt($user->two_factor_secret);

            return is_string($secret) && $this->provider->verify($secret, str_replace(' ', '', $code));
        } catch (Throwable) {
            return false;
        }
    }
}
