<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\ShopClient;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets only the server-rendered shop through (ADR 0045): a bearer token `shp_…` of a client that has not been revoked.
 * The token is compared by its SHA-256; the client is available as the request attribute `shop_client`.
 * Wrong tokens are counted per caller address: after MAX_FAILURES in a minute that address gets 429 before any lookup,
 * so guessing is limited without one shared limit for all visitors of the shop (ThrottleShopVisitors does that part).
 */
final class AuthenticateShopClient
{
    public const MAX_FAILURES = 20;

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $failures = 'shop-token-failures:'.$request->ip();
        if (RateLimiter::tooManyAttempts($failures, self::MAX_FAILURES)) {
            return new JsonResponse(
                ['message' => __('webshop.too_many_requests'), 'code' => 'rate_limited'],
                429,
                ['Retry-After' => (string) RateLimiter::availableIn($failures)],
            );
        }
        $token = (string) $request->bearerToken();
        $client = str_starts_with($token, ShopClient::PREFIX)
            ? ShopClient::query()->select(['id', 'name', 'last_used_at'])->where('token_hash', ShopClient::hash($token))->whereNull('revoked_at')->first()
            : null;
        if ($client === null) {
            RateLimiter::hit($failures, 60);

            return new JsonResponse(['message' => __('webshop.client_unauthenticated'), 'code' => 'shop_client_unauthenticated'], 401);
        }
        // Last use to the minute is enough and saves a write on every call.
        if ($client->last_used_at === null || $client->last_used_at->lt(now()->subMinute())) {
            ShopClient::query()->whereKey($client->id)->update(['last_used_at' => now()]);
        }
        $request->attributes->set('shop_client', $client);

        return $next($request);
    }
}
