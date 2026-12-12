<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\Role;
use App\Domains\Team\TeamText;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Removes an own role. Default roles stay, and a role that users still have stays too.
 */
final class DeleteRoleController
{
    public function __invoke(Request $request, Role $role, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if ($role->is_default || $role->locked) {
            throw ValidationException::withMessages(['role' => [TeamText::get('role_default')]]);
        }
        $users = $role->users()->count();
        if ($users > 0) {
            throw ValidationException::withMessages(['role' => [trans_choice('team.role_in_use', $users, ['count' => $users])]]);
        }

        $role->delete();
        $audit->record('team.role_deleted', $actor->id, ['role' => $role->key]);

        return new Response(status: 204);
    }
}
