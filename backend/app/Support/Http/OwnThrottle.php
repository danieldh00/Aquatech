<?php

namespace App\Support\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;

/**
 * The `throttle` of this app (bootstrap/app.php). Laravel counts every limit without a name (`throttle:60,1`) of one user
 * together, whatever the route: reading a few screens then used up the 30 uploads a minute of another one (Melding:
 * TAK-0527). Here a limit without a name counts per route. A name (`throttle:60,1,search`) still makes the routes that
 * carry it share one counter.
 */
final class OwnThrottle extends ThrottleRequests
{
    /**
     * @param  Request  $request
     * @param  int|string  $maxAttempts
     * @param  float|int|string  $decayMinutes
     * @param  string  $prefix
     */
    public function handle($request, Closure $next, $maxAttempts = 60, $decayMinutes = 1, $prefix = '')
    {
        if (func_num_args() === 3 && ! is_numeric($maxAttempts)) {
            return parent::handle($request, $next, $maxAttempts);
        }
        if ($prefix === '') {
            // The limit itself is part of the name: a route with its own limit inside a group with another one has two counters.
            $prefix = self::routeName($request)."|{$maxAttempts},{$decayMinutes}|";
        }

        return parent::handle($request, $next, $maxAttempts, (float) $decayMinutes, $prefix);
    }

    private static function routeName(Request $request): string
    {
        $route = $request->route();

        return $route instanceof Route ? implode('|', $route->methods()).' '.$route->uri() : $request->method().' '.$request->path();
    }
}
