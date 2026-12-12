<?php

namespace App\Domains\Webshop\Accounts;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Extra limits of the shop-account routes (ADR 0048), on top of the limit per visitor of the route group: per
 * visitor per hour for registering and recovery, per address for recovery mails and failed sign-ins.
 */
final class AccountLimit
{
    /** Counts one attempt; true when the limit was already reached (the attempt does not count then). */
    public static function exceeded(string $key, int $max, int $decaySeconds): bool
    {
        if (RateLimiter::tooManyAttempts($key, $max)) {
            return true;
        }
        RateLimiter::hit($key, $decaySeconds);

        return false;
    }

    public static function refused(string $message = 'webshop.too_many_requests'): JsonResponse
    {
        return new JsonResponse(['message' => __($message), 'code' => 'rate_limited'], 429);
    }
}
