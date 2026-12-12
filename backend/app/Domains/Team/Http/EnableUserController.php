<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Enables a disabled staff account again. The user signs in with the password they had.
 * Enabling an active account changes nothing and writes no audit entry.
 */
final class EnableUserController
{
    public function __invoke(Request $request, User $user, AuditLog $audit): JsonResponse
    {
        StaffUser::orNotFound($user);
        /** @var User $actor */
        $actor = $request->user();

        if ($user->isDisabled()) {
            $user->forceFill(['disabled_at' => null])->save();
            $audit->record('team.user_enabled', $actor->id, ['target' => $user->id]);
        }

        return new JsonResponse(TeamUserData::from($user));
    }
}
