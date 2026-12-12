<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\AdminGuard;
use App\Domains\Team\TeamText;
use App\Domains\Team\UserAccess;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Disables a staff account: signing in is refused and every open session ends. Nothing is deleted.
 */
final class DisableUserController
{
    public function __invoke(Request $request, User $user, AdminGuard $guard, UserAccess $access, AuditLog $audit): JsonResponse
    {
        StaffUser::orNotFound($user);
        /** @var User $actor */
        $actor = $request->user();

        if ($user->id === $actor->id) {
            throw ValidationException::withMessages(['user' => [TeamText::get('disable_self')]]);
        }

        $sessions = $guard->serialized(function () use ($user, $guard, $access): int {
            if ($guard->isLastActiveAdmin($user)) {
                throw ValidationException::withMessages(['user' => [TeamText::get('last_admin_disable')]]);
            }
            if (! $user->isDisabled()) {
                $user->forceFill(['disabled_at' => now()])->save();
            }

            return $access->revoke($user);
        });

        $audit->record('team.user_disabled', $actor->id, ['target' => $user->id, 'sessions' => $sessions]);

        return new JsonResponse(TeamUserData::from($user));
    }
}
