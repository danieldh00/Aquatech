<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\AdminGuard;
use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use App\Domains\Team\TeamText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Changes name, phone and role of a staff account. The last active administrator keeps a role with `beheer`.
 */
final class UpdateUserController
{
    public function __invoke(UpdateUserRequest $request, User $user, AdminGuard $guard, AuditLog $audit): JsonResponse
    {
        StaffUser::orNotFound($user);
        /** @var User $actor */
        $actor = $request->user();

        $role = Role::query()
            ->select(['id', 'key', 'name', 'kind', 'rights', 'locked'])
            ->where('key', $request->roleKey())
            ->firstOrFail();

        $guard->serialized(function () use ($request, $user, $role, $guard): void {
            if (! in_array(Rights::MANAGE, $role->rights, true) && $guard->isLastActiveAdmin($user)) {
                throw ValidationException::withMessages(['role' => [TeamText::get('last_admin_role')]]);
            }

            $user->forceFill([
                'name' => $request->name(),
                'phone' => $request->phone(),
                'role_id' => $role->id,
            ])->save();
        });
        $user->setRelation('role', $role);

        $audit->record('team.user_updated', $actor->id, ['target' => $user->id, 'role' => $role->key]);

        return new JsonResponse(TeamUserData::from($user));
    }
}
