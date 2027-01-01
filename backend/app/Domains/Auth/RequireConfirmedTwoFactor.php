<?php

namespace App\Domains\Auth;

use App\Domains\Team\Rights;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 2FA is mandatory for users with the right `beheer` or any right on settings, the system, customers, quotes, sales
 * orders or invoices (ASVS 2.x, ADR 0013 and 0198, Rights::requireTwoFactor): such a user without confirmed TOTP only
 * reaches the routes needed to set it up. Other staff may use the app without 2FA.
 * Runs on the whole `api` group, so every new route is protected by default.
 * Fortify's /api/auth/* routes are in the `web` group and are not affected.
 *
 * Relies on the web session (Sanctum SPA cookies) having resolved the user before this runs. Once token
 * auth is added (e.g. the MCP endpoint, P5), put this middleware after Authenticate on those routes.
 */
final class RequireConfirmedTwoFactor
{
    /** Route names such a user without confirmed 2FA may still call. */
    private const array ALLOWED = ['account.me', 'status', 'settings.theme-css'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && self::isMissingFor($user) && ! $request->routeIs(...self::ALLOWED)) {
            return new JsonResponse([
                'message' => __('auth.two_factor_required'),
                'code' => 'two_factor_required',
            ], 403);
        }

        return $next($request);
    }

    /**
     * True when 2FA is mandatory for this user and not confirmed yet. Also decides "Ingelogd blijven" at sign-in.
     */
    public static function isMissingFor(User $user): bool
    {
        return $user->two_factor_confirmed_at === null && Rights::requireTwoFactor($user->rights());
    }
}
