<?php

namespace App\Support\Http;

use App\Support\Tenancy\Tenancy;
use Closure;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Makes a creating request safe to repeat (Melding: TAK-0147): with an `Idempotency-Key` header, a second request with
 * the same key and the same content returns the first answer instead of making the thing twice (a retry after a lost
 * answer, a double tap on a slow connection). Without the header the request runs as always. The key belongs to one
 * user and one route; a key reused for other content is refused. Only a successful answer is remembered (one day,
 * encrypted: it can hold customer data).
 */
final class Idempotency
{
    private const int KEEP_SECONDS = 86400;

    /** Longer than any request may run, so a slow save is never done a second time by a retry. */
    private const int LOCK_SECONDS = 300;

    /**
     * @param  string  $scope  name of the route (part of the cache key)
     * @param  string  $fingerprint  hash of the content, to recognise the same request
     * @param  Closure(): JsonResponse  $handle  does the work once
     */
    public static function once(Request $request, string $scope, string $userId, string $fingerprint, Closure $handle): JsonResponse
    {
        $key = $request->header('Idempotency-Key');
        if (! is_string($key) || preg_match('/^[A-Za-z0-9-]{8,64}$/', $key) !== 1) {
            return $handle();
        }
        $tenantId = app(Tenancy::class)->id();
        $cacheKey = "idempotency:{$tenantId}:{$scope}:{$userId}:{$key}";
        $lock = Cache::lock($cacheKey.':lock', self::LOCK_SECONDS);
        if (! $lock->get()) {
            return new JsonResponse(['message' => 'Dit wordt al opgeslagen.', 'code' => 'busy'], 409);
        }
        try {
            $earlier = self::read($cacheKey);
            if (is_array($earlier) && isset($earlier['hash'], $earlier['status'], $earlier['body'])) {
                if ($earlier['hash'] !== $fingerprint) {
                    return new JsonResponse(['message' => 'Dit is al opgeslagen. Herlaad het scherm.', 'code' => 'idempotency_mismatch'], 409);
                }

                return new JsonResponse($earlier['body'], is_int($earlier['status']) ? $earlier['status'] : 200, ['Idempotent-Replay' => 'true']);
            }
            $response = $handle();
            if ($response->isSuccessful()) {
                Cache::put($cacheKey, Crypt::encrypt(['hash' => $fingerprint, 'status' => $response->getStatusCode(), 'body' => $response->getData(true)]), self::KEEP_SECONDS);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    /** The remembered answer, or null (none, or unreadable after a key change). */
    private static function read(string $cacheKey): mixed
    {
        $stored = Cache::get($cacheKey);
        if (! is_string($stored)) {
            return null;
        }
        try {
            return Crypt::decrypt($stored);
        } catch (DecryptException) {
            return null;
        }
    }
}
