<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Models\User;

/**
 * The team routes only manage staff. A customer account (Klanten domain) answers 404 here, as if it does not exist.
 */
final class StaffUser
{
    public static function orNotFound(User $user): void
    {
        abort_if($user->role?->kind === Rights::KIND_CUSTOMER, 404);
    }
}
