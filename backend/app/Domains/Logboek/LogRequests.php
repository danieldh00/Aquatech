<?php

namespace App\Domains\Logboek;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Logs a request that took longer than `LOG_SLOW_REQUEST_MS` (default 1000 ms) as a "traag" line: method, status and
 * the path with ids, numbers and tokens replaced (no query string, no body, no user data).
 */
final class LogRequests
{
    public function __construct(private readonly AppLog $log) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set('log_started_at', hrtime(true));

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        $started = $request->attributes->get('log_started_at');
        if (! is_int($started)) {
            return;
        }
        $milliseconds = intdiv(hrtime(true) - $started, 1_000_000);
        if ($milliseconds < config()->integer('logboek.slow_request_ms', 1000)) {
            return;
        }
        $path = self::normalize($request->path());
        $this->log->record('warn', 'traag', $request->method().' '.$path.' duurde '.$milliseconds.' ms', requestId: $request->header('X-Request-Id'), durationMs: $milliseconds, data: ['status' => $response->getStatusCode(), 'pad' => $path]);
    }

    /** Replaces what differs per visitor (uuids, numbers, tokens, addresses) by a fixed marker so lines group. */
    public static function normalize(string $path): string
    {
        $parts = array_map(static function (string $segment): string {
            if ($segment === '') {
                return $segment;
            }
            if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $segment) === 1 || ctype_digit($segment)) {
                return ':id';
            }
            if (preg_match('/[@%]/', $segment) === 1) {
                return ':waarde';
            }
            if (preg_match('/^[A-Za-z0-9_.-]{20,}$/', $segment) === 1 && (preg_match('/\d/', $segment) === 1 || strlen($segment) >= 32)) {
                return ':token';
            }

            return strlen($segment) > 60 ? ':waarde' : $segment;
        }, explode('/', $path));

        return '/'.ltrim(implode('/', $parts), '/');
    }
}
