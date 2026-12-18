<?php

namespace App\Domains\Team;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Withdraws every way a user is signed in: the remember token is rotated and, with database sessions, the
 * sessions are deleted. With another session driver the middleware RejectDisabledUser and Sanctum's
 * AuthenticateSession (password hash) still close the door on the next request.
 */
final class UserAccess
{
    /**
     * @return int number of sessions ended
     */
    public function revoke(User $user): int
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        if (config('session.driver') !== 'database') {
            return 0;
        }
        // The sessions table is the framework's and has no tenant_id; the user id is a uuid, unique over all organisations.
        $table = config('session.table');

        return DB::table(is_string($table) ? $table : 'sessions')->where('user_id', $user->id)->delete();
    }
}
