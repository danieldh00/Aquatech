<?php

namespace App\Domains\Team\Http;

use App\Models\User;

/**
 * The fields of a staff user the API returns to an administrator. Never the whole model, never secrets.
 * Expects the relation `role` to be loaded.
 */
final class TeamUserData
{
    /**
     * @return array{id: string, name: string, email: string, phone: string|null, role: array{key: string, name: string}|null, disabled: bool, disabled_at: string|null, invite_pending: bool, two_factor_enabled: bool}
     */
    public static function from(User $user): array
    {
        $role = $user->role;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $role === null ? null : ['key' => $role->key, 'name' => $role->name],
            'disabled' => $user->isDisabled(),
            'disabled_at' => $user->disabled_at?->toIso8601ZuluString(),
            // True until the user has chosen a password with the link from the invitation.
            'invite_pending' => $user->must_change_password,
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
        ];
    }
}
