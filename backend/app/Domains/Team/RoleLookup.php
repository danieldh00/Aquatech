<?php

namespace App\Domains\Team;

/**
 * How other domains find a role without touching the model (e.g. the console command that creates the owner).
 */
final class RoleLookup
{
    public const string ADMIN = 'beheerder';

    public function idByKey(string $key): ?string
    {
        $id = Role::query()->where('key', $key)->value('id');

        return is_string($id) ? $id : null;
    }
}
