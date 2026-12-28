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
 * Changes name, description and rights of a role. The locked role beheerder is refused by the request (422).
 * A role that loses the right `beheer` may not leave the organisation without an active admin.
 */
final class UpdateRoleController
{
    public function __invoke(UpdateRoleRequest $request, Role $role, AdminGuard $guard, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $rights = Rights::withNeeds($request->rights());

        $guard->serialized(function () use ($guard, $role, $rights, $request): void {
            $losesManage = in_array(Rights::MANAGE, $role->rights, true) && ! in_array(Rights::MANAGE, $rights, true);
            if ($losesManage && ! $guard->workingAdmins()->where('role_id', '!=', $role->id)->exists()) {
                throw ValidationException::withMessages(['rights' => [TeamText::get('last_admin_role')]]);
            }

            $role->fill([
                'name' => $request->name(),
                'description' => $request->description(),
                'rights' => $rights,
            ])->save();
        });

        $audit->record('team.role_updated', $actor->id, ['role' => $role->key, 'rights' => implode(',', $role->rights)]);

        return new JsonResponse(RoleData::from($role, $role->users()->count()));
    }
}
