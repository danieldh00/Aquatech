<?php

namespace App\Domains\Monitoring\Health;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate of the health API (Melding: TAK-0314): `Authorization: Bearer <token>` against the stored hash, and at most 60
 * calls a minute per client, then 429. Calls with the right token and calls without it count in separate buckets, so
 * junk calls (even from a shared address) can never use up the dashboard's limit. A missing, wrong or differently sized
 * token gets the same empty 401; the token is never logged or echoed.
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
        $valid = $this->token->matches($request->bearerToken());
        $limiter = self::limiter();
        $key = self::key((string) $request->ip(), $valid);
        if ($limiter->tooManyAttempts($key, self::PER_MINUTE)) {
            return new Response('', 429, ['Retry-After' => (string) $limiter->availableIn($key), 'Cache-Control' => 'no-store']);
        }
        $limiter->hit($key, 60);

        if (! $valid) {
            return new Response('', 401, ['WWW-Authenticate' => 'Bearer', 'Cache-Control' => 'no-store']);
        }

        return $next($request);
    }

    /** The bucket of a client: one for calls with the right token, one for all others. */
    public static function key(string $ip, bool $valid): string
    {
        return 'health-api:'.($valid ? 'ok' : 'refused').':'.hash('sha256', $ip);
    }

    public static function limiter(): RateLimiter
    {
        return new RateLimiter(Cache::store('file'));
    }
}
