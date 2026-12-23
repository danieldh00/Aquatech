<?php

namespace App\Domains\Auth;

use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

/**
 * Changes the owner's password (PUT /api/auth/user/password). Requires the current password.
 * Sanctum's AuthenticateSession (fortify.middleware) then stores the new hash for this session; other sessions are signed out.
 * The sessions of the same account in the shop end here: they do not carry the password hash.
 */
final class UpdateUserPassword implements UpdatesUserPasswords
{
    public function __construct(private readonly ShopSessions $shopSessions) {}

    /**
     * @param  User  $user
     * @param  array<string, mixed>  $input
     */
    public function update($user, array $input): void
    {
        /** @var array{password: string} $valid */
        $valid = Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', Password::min(12)->max(72)->uncompromised(), 'confirmed'],
        ])->validateWithBag('updatePassword');

        // A new password of the user's own also answers a forced change (administrator created the account or reset it).
        $user->forceFill(['password' => $valid['password'], 'must_change_password' => false])->save();
        $this->shopSessions->endAll($user->id);
        PasswordTokens::forget($user->email);
    }
}
