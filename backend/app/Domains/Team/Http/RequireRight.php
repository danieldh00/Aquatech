<?php

namespace App\Domains\Team\Http;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware `right:<key>`: only a signed-in user whose role has this right passes (ADR 0020).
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

        if (! $user instanceof User || ! $user->hasRight($right)) {
            return new JsonResponse(['message' => __('team.forbidden'), 'code' => 'forbidden'], 403);
        }

        return $next($request);
    }
}
