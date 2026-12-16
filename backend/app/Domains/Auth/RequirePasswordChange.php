<?php

namespace App\Domains\Auth;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user flagged `must_change_password` (set when an administrator creates an account or resets the password, TAK-0066)
 * can only change the password until that is done. Changing it (`PUT /api/auth/user/password`) and signing out are
 * Fortify routes outside the `api` group, so they stay open. Runs on the whole `api` group, like the 2FA gate.
 */
final class RequirePasswordChange
{
    /** Route names a flagged user may still call: the own account (for the screen), status and the theme. */
    private const array ALLOWED = ['account.me', 'status', 'settings.theme-css'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user instanceof User && $user->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            return new JsonResponse([
                'message' => __('auth.password_change_required'),
                'code' => 'password_change_required',
            ], 403);
        }

        return $next($request);
    }
}
