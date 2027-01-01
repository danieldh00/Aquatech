<?php

namespace App\Domains\Archive;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Throwable;

/** Asks the own password and the code of two-step verification again, before something that an open session is not enough for, such as deleting for good. */
final class ConfirmIdentity
{
    /** @throws ValidationException Without confirmed two-step verification too. */
    public static function check(User $user, string $password, string $code): void
    {
        if (! Hash::check($password, $user->password)) {
            throw ValidationException::withMessages(['password' => 'Het wachtwoord klopt niet.']);
        }
        if ($user->two_factor_confirmed_at === null || $user->two_factor_secret === null) {
            throw ValidationException::withMessages(['code' => 'Zet eerst tweestapsverificatie aan in Mijn profiel.']);
        }
        try {
            $secret = decrypt($user->two_factor_secret);
            $valid = $code !== '' && is_string($secret) && app(TwoFactorAuthenticationProvider::class)->verify($secret, $code);
        } catch (Throwable) {
            $valid = false;
        }
        if (! $valid) {
            throw ValidationException::withMessages(['code' => 'De code klopt niet.']);
        }
    }
}
