<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\UserAccess;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An administrator signs a user out on every device ("Uitloggen" in the old Gebruikers screen): the remember token is
 * rotated and the open sessions end. The account stays enabled; the user can sign in again.
 */
final class EndUserSessionsController
{
    public function __invoke(Request $request, User $user, UserAccess $access, AuditLog $audit): JsonResponse
    {
        StaffUser::orNotFound($user);
        /** @var User $actor */
        $actor = $request->user();

        $sessions = $access->revoke($user);
        $audit->record('team.user_sessions_ended', $actor->id, ['target' => $user->id, 'sessions' => $sessions]);

        return new JsonResponse(['ended_sessions' => $sessions]);
    }
}
