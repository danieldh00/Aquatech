<?php

namespace App\Domains\Account;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Throwable;

/**
 * "Uitzetten" on Mijn profiel (like the old app): turns the own two-step verification off after the current password
 * and a code from the authenticator app or one recovery code. The Fortify action fires the event that mails the owner
 * and writes the audit line; for roles that require 2FA the app asks to set it up again afterwards.
 */
final class DisableTwoFactorController
{
    public function __invoke(Request $request, DisableTwoFactorAuthentication $disable): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'max:1024'], 'code' => ['required', 'string', 'max:64']]);
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['password' => 'Het wachtwoord klopt niet.']);
        }
        if ($user->two_factor_confirmed_at === null || ! $this->codeIsValid($user, trim($request->string('code')->toString()))) {
            throw ValidationException::withMessages(['code' => 'De code klopt niet.']);
        }

        $disable($user);

        return new JsonResponse(['disabled' => true]);
    }

    /** A TOTP code of the authenticator app (Fortify's provider refuses a replay of a used code), or one of the unused recovery codes. */
    private function codeIsValid(User $user, string $code): bool
    {
        try {
            $secret = $user->two_factor_secret === null ? null : decrypt($user->two_factor_secret);
            if (is_string($secret) && app(TwoFactorAuthenticationProvider::class)->verify($secret, str_replace(' ', '', $code))) {
                return true;
            }
            $raw = $user->two_factor_recovery_codes === null ? '[]' : decrypt($user->two_factor_recovery_codes);
            $codes = is_string($raw) ? json_decode($raw, true, 4, JSON_THROW_ON_ERROR) : null;

            if (! is_array($codes)) {
                return false;
            }
            $match = false;
            foreach ($codes as $recoveryCode) {
                // No early exit and a constant-time comparison per code.
                $match = (is_string($recoveryCode) && hash_equals($recoveryCode, $code)) || $match;
            }

            return $match;
        } catch (Throwable) {
            return false;
        }
    }
}
