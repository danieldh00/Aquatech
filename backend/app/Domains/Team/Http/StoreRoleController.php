<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Adds an own role. Rights that need another right bring it along (Rights::withNeeds).
 */
final class StoreRoleController
{
    public function __invoke(StoreRoleRequest $request, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $role = new Role;
        $role->forceFill([
            'key' => $request->key(),
            'name' => $request->name(),
            'description' => $request->description(),
            'kind' => $request->kind(),
            'rights' => Rights::withNeeds($request->rights()),
            'locked' => false,
            'is_default' => false,
        ])->save();

        $audit->record('team.role_created', $actor->id, ['role' => $role->key, 'rights' => implode(',', $role->rights)]);

        return new JsonResponse(RoleData::from($role, 0), 201);
    }
}
