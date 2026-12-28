<?php

namespace App\Domains\Team;

use App\Domains\Push\PushDevices;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Withdraws every way a user is signed in: the remember token is rotated, the sessions in
 * the shop end, the phones get no notifications any more and, with database sessions, the app sessions are deleted. With another session driver the middleware RejectDisabledUser and Sanctum's
 * AuthenticateSession (password hash) still close the door on the next request.
 */
final class UserAccess
{
    public function __construct(private readonly ShopSessions $shopSessions, private readonly PushDevices $phones) {}

    /**
     * @return int number of sessions ended, in the app and in the shop
     */
    public function revoke(User $user): int
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        $this->phones->forgetAll($user->id);
        $shop = $this->shopSessions->endAll($user->id);

        if (config('session.driver') !== 'database') {
            return $shop;
        }
        // The sessions table is the framework's and has no tenant_id; the user id is a uuid, unique over all organisations.
        $table = config('session.table');

        return $shop + DB::table(is_string($table) ? $table : 'sessions')->where('user_id', $user->id)->delete();
    }
}
