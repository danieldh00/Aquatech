<?php

namespace App\Domains\Team\Http;

use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A disabled account cannot use the API, also not with a session that was still open (ADR 0020).
 * Runs on the whole `api` group. Answers 401, so the SPA sends the user to the sign-in screen.
 */
final class RejectDisabledUser
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isDisabled()) {
            return new JsonResponse(['message' => __('team.account_disabled'), 'code' => 'account_disabled'], 401);
        }

        return $next($request);
    }
}
