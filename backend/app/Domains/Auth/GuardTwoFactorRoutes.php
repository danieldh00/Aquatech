<?php

namespace App\Domains\Auth;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-step verification that is on only goes off with the password and a code (ADR 0147, `POST /api/account/two-factor/disable`),
 * and the same proof gives new recovery codes (`POST /api/account/two-factor/recovery-codes`, Melding: TAK-0551).
 * Fortify brings routes of its own that ask for the password alone: the one that switches it off does not exist here, and the
 * ones that make or show a secret or recovery codes only work while it is not on yet (Melding: TAK-0531).
 */
final class GuardTwoFactorRoutes
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('two-factor.disable')) {
            abort(404);
        }
        $user = $request->user();
        if ($request->routeIs('two-factor.enable', 'two-factor.confirm', 'two-factor.qr-code', 'two-factor.secret-key', 'two-factor.recovery-codes', 'two-factor.regenerate-recovery-codes') && $user instanceof User && $user->two_factor_confirmed_at !== null) {
            return new JsonResponse(['message' => __('auth.two_factor_already_on'), 'code' => 'two_factor_already_on'], 409);
        }

        return $next($request);
    }
}
