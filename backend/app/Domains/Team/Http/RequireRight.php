<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `right:<key>`: only a signed-in user whose role has this right passes (ADR 0020 and 0168).
 *
 * - `right:<domain>`: the level follows the method: reading needs `inzien`, every other method `bewerken`
 * - `right:<domain>.<level or action>`, `right:gegevens.<group>`, ...: exactly that right
 * - `a|b`: one of them is enough
 *
 * Placed before route model binding in the middleware order (bootstrap/app.php), so a user without the
 * right gets 403 and never learns whether an id exists.
 */
final class RequireRight
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $right): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! array_any(Rights::forRoute($right, $request->method()), $user->hasRight(...))) {
            return new JsonResponse(['message' => __('team.forbidden'), 'code' => 'forbidden'], 403);
        }

        return $next($request);
    }
}
