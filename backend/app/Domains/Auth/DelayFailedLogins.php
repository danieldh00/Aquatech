<?php

namespace App\Domains\Auth;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a sign-in attempt while the rising delay after repeated failures runs (TAK-0066). The refused attempt itself
 * does not extend the wait, so waiting always helps. Only acts on the sign-in route and on the step with the code.
 */
final class DelayFailedLogins
{
    public function __construct(private readonly LoginDelay $delay) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $wait = $this->wait($request);
        if ($wait > 0) {
            return new JsonResponse([
                'message' => __('auth.login_delayed', ['seconds' => $wait]),
                'code' => 'login_delayed',
                'retry_after' => $wait,
            ], 429, ['Retry-After' => (string) $wait]);
        }

        return $next($request);
    }

    private function wait(Request $request): int
    {
        if ($request->routeIs('login.store')) {
            $account = $request->input(Fortify::username());

            return $this->delay->remaining(is_string($account) ? $account : '', $request->ip());
        }
        // The account that passed the password step, as Fortify remembers it for the code.
        $userId = $request->routeIs('two-factor.login.store') ? $request->session()->get('login.id') : null;

        return is_string($userId) ? $this->delay->codeRemaining($userId) : 0;
    }
}
