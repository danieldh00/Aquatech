<?php

namespace App\Domains\Account;

use App\Domains\Auth\Microsoft\AccountLink;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Throwable;

/**
 * "Uitzetten" on Mijn profiel (like the old app): turns the own two-step verification off after the current password
 * and a code from the authenticator app or one recovery code. The Fortify action fires the event that mails the owner
 * and writes the audit line; for roles that require 2FA the app asks to set it up again afterwards.
 */
final class DisableTwoFactorController
{
    public function __invoke(TwoFactorProofRequest $request, AuthenticatorCode $authenticator, DisableTwoFactorAuthentication $disable, AccountLink $links): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['password' => 'Het wachtwoord klopt niet.']);
        }
        if ($user->two_factor_confirmed_at === null || ! $this->codeIsValid($authenticator, $user, trim($request->string('code')->toString()))) {
            throw ValidationException::withMessages(['code' => 'De code klopt niet.']);
        }

        $disable($user);
        // The Microsoft link stands on the two-step verification; its card in Mijn profiel goes away with it.
        $links->remove($user);

        return new JsonResponse(['disabled' => true]);
    }

    /** A code of the authenticator app, or one of the unused recovery codes. */
    private function codeIsValid(AuthenticatorCode $authenticator, User $user, string $code): bool
    {
        if ($authenticator->isValid($user, $code)) {
            return true;
        }
        try {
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
