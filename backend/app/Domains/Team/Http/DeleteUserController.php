<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\AdminGuard;
use App\Domains\Team\TeamText;
use App\Domains\Team\UserAccess;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a staff account for good (GDPR), after the administrator typed the password again. Not the own account and
 * not the last active administrator. Sessions end first. Plans, quotes, work orders and bookings stay (company
 * records): their reference to the user is cleared by the database (nullOnDelete), the audit log keeps the bare id.
 */
final class DeleteUserController
{
    public function __invoke(DeleteUserRequest $request, User $user, AdminGuard $guard, UserAccess $access, AuditLog $audit): JsonResponse
    {
        StaffUser::orNotFound($user);
        /** @var User $actor */
        $actor = $request->user();

        if (! Hash::check($request->string('password')->toString(), $actor->password)) {
            $audit->record('team.user_delete_refused', $actor->id, ['target' => $user->id, 'reason' => 'password']);
            throw ValidationException::withMessages(['password' => [TeamText::get('delete_password_wrong')]]);
        }
        if ($user->id === $actor->id) {
            throw ValidationException::withMessages(['user' => [TeamText::get('delete_self')]]);
        }

        $sessions = $guard->serialized(function () use ($user, $guard, $access): int {
            if ($guard->isLastActiveAdmin($user)) {
                throw ValidationException::withMessages(['user' => [TeamText::get('last_admin_delete')]]);
            }
            $ended = $access->revoke($user);
            $user->delete();

            return $ended;
        });

        $audit->record('team.user_deleted', $actor->id, ['target' => $user->id, 'sessions' => $sessions]);

        return new JsonResponse(['deleted' => true]);
    }
}
