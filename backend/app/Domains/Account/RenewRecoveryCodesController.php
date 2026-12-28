<?php

namespace App\Domains\Account;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;

/**
 * "Nieuwe herstelcodes maken" on Mijn profiel (Melding: TAK-0551): after the current password and a code from the
 * authenticator app the old recovery codes stop working and the new ones are shown once. A recovery code is not enough:
 * one that leaked would otherwise give a whole new set. The Fortify action fires the event that mails the owner and
 * writes the audit line.
 */
final class RenewRecoveryCodesController
{
    public function __invoke(TwoFactorProofRequest $request, AuthenticatorCode $authenticator, GenerateNewRecoveryCodes $generate): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['password' => 'Het wachtwoord klopt niet.']);
        }
        if ($user->two_factor_confirmed_at === null || ! $authenticator->isValid($user, trim($request->string('code')->toString()))) {
            throw ValidationException::withMessages(['code' => 'De code klopt niet. Vul de code in die de app nu toont, geen herstelcode.']);
        }

        $generate($user);

        return new JsonResponse(['codes' => $user->recoveryCodes()], 200, ['Cache-Control' => 'no-store']);
    }
}
