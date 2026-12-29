<?php

namespace App\Domains\Auth\Http\Microsoft;

use App\Domains\Account\AuthenticatorCode;
use App\Domains\Account\TwoFactorProofRequest;
use App\Domains\Auth\Microsoft\AccountLink;
use App\Domains\Auth\Microsoft\MicrosoftLogin;
use App\Domains\Auth\Microsoft\MicrosoftSignIn;
use App\Domains\Auth\Microsoft\MicrosoftSignInError;
use App\Domains\Auth\Microsoft\PendingSignIn;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * "Microsoft-account" on Mijn profiel: shows, links and unlinks the own account. A link is a new way in that skips the
 * own second step, so making one asks for the password and a code of the authenticator app (no recovery code, as with new
 * recovery codes). Unlinking only takes a way in away and needs neither.
 */
final class LinkMicrosoftController
{
    public function show(Request $request): JsonResponse
    {
        $user = self::user($request);

        return new JsonResponse([
            'available' => (new MicrosoftLogin)->configured(),
            'account' => $user->microsoft_object_id === null ? null : ($user->microsoft_account ?? ''),
            'linked_at' => $user->microsoft_linked_at?->toIso8601String(),
        ]);
    }

    public function store(TwoFactorProofRequest $request, AuthenticatorCode $authenticator, MicrosoftSignIn $microsoft): JsonResponse
    {
        $user = self::user($request);
        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['password' => 'Het wachtwoord klopt niet.']);
        }
        if ($user->two_factor_confirmed_at === null || ! $authenticator->isValid($user, trim($request->string('code')->toString()))) {
            throw ValidationException::withMessages(['code' => 'De code klopt niet. Vul de code in die de app nu toont, geen herstelcode.']);
        }
        $login = new MicrosoftLogin;
        if (! $login->configured() || ! $request->hasSession()) {
            $error = new MicrosoftSignInError($login->configured() ? 'no_session' : 'not_configured');

            return new JsonResponse(['message' => $error->getMessage(), 'code' => 'microsoft_'.$error->reason], 409);
        }

        return new JsonResponse(['url' => $microsoft->address($login, PendingSignIn::start($request->session(), linkFor: $user->id), choose: true)]);
    }

    public function destroy(Request $request, AccountLink $links): JsonResponse
    {
        $links->remove(self::user($request));

        return new JsonResponse(['unlinked' => true]);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
