<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Role;
use Illuminate\Http\JsonResponse;

/**
 * All roles of the organisation with the number of users per role (one query, no N+1).
 */
final class ListRolesController
{
    public function __invoke(): JsonResponse
    {
        $roles = Role::query()
            ->select(['id', 'key', 'name', 'description', 'kind', 'rights', 'locked', 'is_default'])
            ->withCount('users')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        $data = [];
        foreach ($roles as $role) {
            $count = $role->getAttribute('users_count');
            $data[] = RoleData::from($role, is_numeric($count) ? (int) $count : 0);
        }

        return new JsonResponse(['data' => $data]);
    }
}
