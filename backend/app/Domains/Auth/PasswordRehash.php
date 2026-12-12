<?php

namespace App\Domains\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * After a successful password check: replaces a hash of the old app (ADR 0085), or one with outdated options, by a
 * hash of this app. Called at every sign-in before the session starts, so the session keeps the new hash.
 */
final class PasswordRehash
{
    public static function ifNeeded(User $user, #[\SensitiveParameter] string $password): void
    {
        if (Hash::needsRehash($user->password)) {
            // Not a change by a person: updated_at stays, so the import still sees the account as untouched.
            $user->timestamps = false;
            $user->forceFill(['password' => $password])->save();
            $user->timestamps = true;
        }
    }
}
