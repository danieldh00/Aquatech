<?php

namespace App\Domains\Team\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Team\Invitation;
use App\Domains\Team\RoleLookup;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Adds a staff account and invites the user by mail to choose a password (ADR 0020).
 */
final class StoreUserController
{
    public function __invoke(StoreUserRequest $request, RoleLookup $roles, Invitation $invitation, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $roleId = $roles->idByKey($request->roleKey());
        abort_if($roleId === null, 404);

        $user = DB::transaction(function () use ($request, $roleId, $invitation, $audit, $actor): User {
            $user = new User;
            $user->forceFill([
                'name' => $request->name(),
                'email' => $request->email(),
                'phone' => $request->phone(),
                'role_id' => $roleId,
                // Nobody knows this value: the account is unusable until the user sets a password with the link.
                'password' => Str::random(64),
                'must_change_password' => true,
            ])->save();

            $invitation->send($user, $actor);
            $audit->record('team.user_created', $actor->id, ['target' => $user->id, 'role' => $request->roleKey()]);

            return $user;
        });

        return new JsonResponse(TeamUserData::from($user), 201);
    }
}
