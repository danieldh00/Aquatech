<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\ShopClient;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Limits the shop routes per visitor of the shop, not per caller address (ADR 0046). The shop calls from one server,
 * so a limit per address would let one visitor stop checkout for everybody. The shop names its visitor in the header
 * `X-Shop-Visitor` (an opaque id of at most 128 characters, such as a hash of the visitor's address); without it the
 * address of the caller counts. A wider limit per shop client is the ceiling. Runs after AuthenticateShopClient.
 *
 * Usage: `ThrottleShopVisitors::class.':orders,60,6000'` = bucket, per visitor per minute, per client per minute.
 */
final class ThrottleShopVisitors
{
    private const DECAY_SECONDS = 60;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $bucket, string $perVisitor, string $perClient): Response
    {
        $client = $request->attributes->get('shop_client');
        $clientId = $client instanceof ShopClient ? (string) $client->id : 'none';
        $keys = [
            "shop:{$bucket}:visitor:{$clientId}:".self::visitorOf($request) => (int) $perVisitor,
            "shop:{$bucket}:client:{$clientId}" => (int) $perClient,
        ];
        foreach ($keys as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                $retry = RateLimiter::availableIn($key);

                return new JsonResponse(
                    ['message' => __('webshop.too_many_requests'), 'code' => 'rate_limited'],
                    429,
                    ['Retry-After' => (string) $retry],
                );
            }
        }
        foreach (array_keys($keys) as $key) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
        }

        return $next($request);
    }

    /** The visitor of the shop as a hash: the header X-Shop-Visitor, or the caller's address without it. */
    public static function visitorOf(Request $request): string
    {
        $visitor = $request->header('X-Shop-Visitor');
        $visitor = is_string($visitor) && preg_match('/^[\x21-\x7E]{1,128}$/', $visitor) === 1 ? $visitor : 'ip:'.$request->ip();

        return hash('sha256', $visitor);
    }
}
