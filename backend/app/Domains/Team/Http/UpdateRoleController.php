<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Changes name, description and rights of a role. The locked role beheerder is refused by the request (422).
 */
final class UpdateRoleController
{
    public function __invoke(UpdateRoleRequest $request, Role $role, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $role->fill([
            'name' => $request->name(),
            'description' => $request->description(),
            'rights' => Rights::withNeeds($request->rights()),
        ])->save();

        $audit->record('team.role_updated', $actor->id, ['role' => $role->key, 'rights' => implode(',', $role->rights)]);

        return new JsonResponse(RoleData::from($role, $role->users()->count()));
    }
}
