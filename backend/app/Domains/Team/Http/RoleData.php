<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Domains\Team\Role;

/**
 * The fields of a role the API returns. Never the whole model.
 */
final class RoleData
{
    /**
     * @return array{id: string, key: string, name: string, description: string|null, kind: string, rights: list<string>, locked: bool, is_default: bool, users_count: int}
     */
    public static function from(Role $role, int $usersCount): array
    {
        return [
            'id' => $role->id,
            'key' => $role->key,
            'name' => $role->name,
            'description' => $role->description,
            'kind' => $role->kind,
            'rights' => Rights::withNeeds($role->rights),
            'locked' => $role->locked,
            'is_default' => $role->is_default,
            'users_count' => $usersCount,
        ];
    }
}
