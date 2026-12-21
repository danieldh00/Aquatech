<?php

namespace App\Domains\Monitoring\Health;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate of the health API (Melding: TAK-0314): first the limit, 60 calls a minute per client, then
 * `Authorization: Bearer <token>` against the stored hash. A missing, wrong or differently sized token gets the same
 * empty 401; the token is never logged or echoed. Guessing counts against the limit.
 *
 * The limit lives in the file cache on the storage volume, not in the database cache the other routes use, so the
 * health API keeps answering (and reports the database `down`) while the database is unreachable.
 */
final class RequireHealthToken
{
    public const int PER_MINUTE = 60;

    public function __construct(private readonly HealthToken $token) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $limiter = self::limiter();
        $key = 'health-api:'.sha1((string) $request->ip());
        if ($limiter->tooManyAttempts($key, self::PER_MINUTE)) {
            return new Response('', 429, ['Retry-After' => (string) $limiter->availableIn($key), 'Cache-Control' => 'no-store']);
        }
        $limiter->hit($key, 60);

        if (! $this->token->matches($request->bearerToken())) {
            return new Response('', 401, ['WWW-Authenticate' => 'Bearer', 'Cache-Control' => 'no-store']);
        }

        return $next($request);
    }

    public static function limiter(): RateLimiter
    {
        return new RateLimiter(Cache::store('file'));
    }
}
