<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Auth\Microsoft\AccountLink;
use App\Domains\Auth\SecurityChangeMail;
use App\Domains\Team\TeamText;
use App\Domains\Team\UserAccess;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * An administrator removes the 2FA of another user (lost authenticator), with the linked Microsoft account that stands in for it. All sessions of that user end and the
 * user gets a mail; a user with the right `beheer` must set up 2FA again before using the app.
 */
final class ResetUserTwoFactorController
{
    public function __invoke(Request $request, User $user, UserAccess $access, AuditLog $audit): JsonResponse
    {
        StaffUser::orNotFound($user);
        /** @var User $actor */
        $actor = $request->user();

        // The own 2FA is managed on the security screen, with the password confirmed.
        if ($user->id === $actor->id) {
            throw ValidationException::withMessages(['user' => [TeamText::get('two_factor_self')]]);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ] + AccountLink::NONE)->save();
        $sessions = $access->revoke($user);

        $audit->record('2fa.reset', $actor->id, ['target' => $user->id, 'sessions' => $sessions, 'via' => 'team']);
        Mail::to($user->email)->queue(new SecurityChangeMail('tweestapsverificatie uitgezet door een beheerder'));

        return new JsonResponse(TeamUserData::from($user));
    }
}
