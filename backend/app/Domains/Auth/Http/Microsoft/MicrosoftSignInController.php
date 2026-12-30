<?php

namespace App\Domains\Auth\Http\Microsoft;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\Microsoft\AccountLink;
use App\Domains\Auth\Microsoft\MicrosoftIdentity;
use App\Domains\Auth\Microsoft\MicrosoftLogin;
use App\Domains\Auth\Microsoft\MicrosoftSignIn;
use App\Domains\Auth\Microsoft\MicrosoftSignInError;
use App\Domains\Auth\Microsoft\PendingSignIn;
use App\Domains\Auth\RequireConfirmedTwoFactor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "Inloggen met Microsoft" (ADR 0182). The browser goes to Microsoft and returns to the page /app/microsoft, which hands
 * the one-time code to `complete` here. Because that page makes the call, the session cookie can stay SameSite=Strict.
 * The same return page finishes linking an account from Mijn profiel (LinkMicrosoftController).
 */
final class MicrosoftSignInController
{
    public function __construct(
        private readonly MicrosoftSignIn $microsoft,
        private readonly AccountLink $links,
        private readonly AuditLog $audit,
    ) {}

    /** GET /api/auth/microsoft: whether the sign-in page shows the button. */
    public function show(): JsonResponse
    {
        return new JsonResponse(['enabled' => (new MicrosoftLogin)->configured()]);
    }

    /** POST /api/auth/microsoft: the address at Microsoft to go to. */
    public function start(StartMicrosoftSignInRequest $request): JsonResponse
    {
        $login = new MicrosoftLogin;
        if (! $login->configured()) {
            return self::refusal(new MicrosoftSignInError('not_configured'));
        }
        if (! $request->hasSession()) {
            return self::refusal(new MicrosoftSignInError('no_session'));
        }
        $pending = PendingSignIn::start($request->session(), remember: $request->boolean('remember'), back: $request->string('back')->toString());

        return new JsonResponse(['url' => $this->microsoft->address($login, $pending, $request->boolean('choose'))]);
    }

    /** POST /api/auth/microsoft/complete: signs in or links, whatever this browser started. */
    public function complete(CompleteMicrosoftSignInRequest $request): JsonResponse
    {
        $user = null;
        try {
            if (! $request->hasSession()) {
                throw new MicrosoftSignInError('no_session');
            }
            $pending = PendingSignIn::take($request->session(), $request->string('state')->toString());
            $login = new MicrosoftLogin;
            if (! $login->configured()) {
                throw new MicrosoftSignInError('not_configured');
            }
            $code = $request->string('code')->toString();
            if ($code === '') {
                throw new MicrosoftSignInError($request->input('error') === 'access_denied' ? 'cancelled' : 'refused');
            }
            $identity = $this->microsoft->identity($login, $pending, $code);
            if ($pending->linkFor !== null) {
                return $this->link($request, $pending, $identity);
            }
            $user = $this->links->find($identity);

            return $this->signIn($request, $pending, $login, $identity, $user);
        } catch (MicrosoftSignInError $error) {
            $this->audit->record('auth.microsoft_refused', $user?->id, ['reason' => $error->reason]);

            return self::refusal($error);
        }
    }

    /** @throws MicrosoftSignInError */
    private function link(Request $request, PendingSignIn $pending, MicrosoftIdentity $identity): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User || $user->id !== $pending->linkFor) {
            throw new MicrosoftSignInError('other_user');
        }
        $this->links->make($user, $identity);

        return new JsonResponse(['status' => 'linked']);
    }

    /** @throws MicrosoftSignInError */
    private function signIn(Request $request, PendingSignIn $pending, MicrosoftLogin $login, MicrosoftIdentity $identity, ?User $user): JsonResponse
    {
        // As the sign-in with a password: only for a browser that is not signed in, so nothing of another session carries over.
        if ($request->user() !== null) {
            throw new MicrosoftSignInError('already_in');
        }
        if ($user === null) {
            throw new MicrosoftSignInError('not_linked');
        }
        // The same doors as the sign-in with a password (FortifyServiceProvider): a disabled account and a webshop customer stay out.
        if ($user->isDisabled()) {
            throw new MicrosoftSignInError('disabled');
        }
        if ($user->isCustomer()) {
            throw new MicrosoftSignInError('customer');
        }
        $remember = $pending->remember && ! RequireConfirmedTwoFactor::isMissingFor($user);

        // Microsoft stands in for the second step when it says there was one, or when an administrator left that step to
        // Microsoft (ADR 0183). Otherwise the own code follows, through the challenge of Fortify, exactly as after a password.
        $seen = ['second_step' => $identity->secondStep(), 'left_to_microsoft' => $login->trustsMfa, 'methods' => mb_substr(implode(',', $identity->methods), 0, 200)];
        if (! $identity->secondStep() && ! $login->trustsMfa && $user->two_factor_confirmed_at !== null) {
            $request->session()->put(['login.id' => $user->id, 'login.remember' => $remember]);

            $this->audit->record('auth.microsoft_code_asked', $user->id, $seen);

            return new JsonResponse(['status' => 'code', 'back' => $pending->back]);
        }

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $this->audit->record('auth.microsoft_passed', $user->id, $seen);

        return new JsonResponse(['status' => 'signed_in', 'back' => $pending->back]);
    }

    private static function refusal(MicrosoftSignInError $error): JsonResponse
    {
        return new JsonResponse(['message' => $error->getMessage(), 'code' => 'microsoft_'.$error->reason], 409);
    }
}
