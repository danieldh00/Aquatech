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
 * Changes name, phone, role and the personal rights of a staff account. Only the differences from the role are stored, so
 * a later change of the role reaches everyone who has it. The last active administrator keeps a role with `beheer`.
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

        $wanted = $request->rights();
        $changes = $wanted === null ? $user->right_changes : Rights::differences($role->rights, $wanted);
        // The administrator always has everything, so there is nothing to differ from.
        if (in_array(Rights::MANAGE, $role->rights, true) || $changes === ['added' => [], 'removed' => []]) {
            $changes = null;
        }

        $guard->serialized(function () use ($request, $user, $role, $guard, $changes): void {
            if (! in_array(Rights::MANAGE, $role->rights, true) && $guard->isLastActiveAdmin($user)) {
                throw ValidationException::withMessages(['role' => [TeamText::get('last_admin_role')]]);
            }

            $user->forceFill([
                'name' => $request->name(),
                'phone' => $request->phone(),
                'role_id' => $role->id,
                'right_changes' => $changes,
            ])->save();
        });
        $user->setRelation('role', $role);

        $audit->record('team.user_updated', $actor->id, ['target' => $user->id, 'role' => $role->key, 'extra' => implode(',', $changes['added'] ?? []), 'beperkt' => implode(',', $changes['removed'] ?? [])]);

        return new JsonResponse(TeamUserData::from($user));
    }
}
