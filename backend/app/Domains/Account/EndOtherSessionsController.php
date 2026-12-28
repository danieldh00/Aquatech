<?php

namespace App\Domains\Account;

use App\Domains\Audit\AuditLog;
use App\Domains\Push\PushDevices;
use App\Domains\Webshop\Accounts\ShopSessions;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * "Overal elders uitloggen" (ADR 0013): withdraws "Ingelogd blijven" on every device by rotating the remember token, and
 * ends the user's other sessions, those in the shop included. The phones get no notifications any more. The current session stays signed in. Meant for a lost or shared device.
 */
final class EndOtherSessionsController
{
    public function __invoke(Request $request, ShopSessions $shopSessions, PushDevices $phones, AuditLog $audit): JsonResponse
    {
        // Ending sessions only works with the database driver; anything else would report a false success
        // (same rule as the emergency brake auth:revoke-sessions). Refuse before changing anything.
        if (config('session.driver') !== 'database') {
            return new JsonResponse(['message' => __('auth.sessions_unsupported')], 503);
        }

        /** @var User $user */
        $user = $request->user();

        // A new token makes every remember cookie, also the one of this browser, worthless.
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        $phones->forgetAll($user->id);

        // The sessions table is the framework's and has no tenant_id; the user id is a uuid, unique over all organisations.
        $table = config('session.table');
        $sessions = DB::table(is_string($table) ? $table : 'sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete() + $shopSessions->endAll($user->id);

        // This browser's own remember cookie no longer matches; drop it so it does not keep being tried.
        Cookie::queue(Cookie::forget(Auth::guard('web')->getRecallerName()));

        $audit->record('auth.other_sessions_ended', $user->id, ['sessions' => $sessions]);

        return new JsonResponse(['ended_sessions' => $sessions]);
    }
}
