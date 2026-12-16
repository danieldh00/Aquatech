<?php

namespace App\Domains\Auth;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a sign-in attempt while the rising delay after repeated failures runs (TAK-0066). The refused attempt itself
 * does not extend the wait, so waiting always helps. Only acts on the sign-in route.
 */
final class DelayFailedLogins
{
    public function __construct(private readonly LoginDelay $delay) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('login.store')) {
            return $next($request);
        }
        $account = $request->input(Fortify::username());
        $wait = $this->delay->remaining(is_string($account) ? $account : '', $request->ip());
        if ($wait > 0) {
            return new JsonResponse([
                'message' => __('auth.login_delayed', ['seconds' => $wait]),
                'code' => 'login_delayed',
                'retry_after' => $wait,
            ], 429, ['Retry-After' => (string) $wait]);
        }

        return $next($request);
    }
}
