<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\Invitation;
use App\Domains\Team\TeamText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Sends the "wachtwoord instellen" mail again: for an invitation that expired, or for a user who lost the password.
 * The current password keeps working until the link is used.
 */
final class InviteUserController
{
    public function __invoke(Request $request, User $user, Invitation $invitation, AuditLog $audit): JsonResponse
    {
        StaffUser::orNotFound($user);
        /** @var User $actor */
        $actor = $request->user();

        if ($user->isDisabled()) {
            throw ValidationException::withMessages(['user' => [TeamText::get('invite_disabled')]]);
        }

        $invitation->send($user);
        $audit->record('team.user_invited', $actor->id, ['target' => $user->id]);

        return new JsonResponse(['message' => TeamText::get('invite_sent')]);
    }
}
