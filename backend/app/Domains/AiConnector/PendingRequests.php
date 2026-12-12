<?php

namespace App\Domains\AiConnector;

use Illuminate\Support\Facades\Cache;

/**
 * Authorization requests waiting on the consent screen, in the cache for ten minutes. The id travels in the address
 * of the consent screen; the cache key is its hash. A decision takes the request out, so it counts once.
 */
final class PendingRequests
{
    public const int TTL_SECONDS = 600;

    public function put(PendingRequest $request): string
    {
        $id = Tokens::base64url(random_bytes(24));
        Cache::put(self::key($id), $request->toArray(), self::TTL_SECONDS);

        return $id;
    }

    /**
     * The request for this user. The first signed-in user who opens it claims it; for anyone else it does not exist.
     */
    public function claim(string $id, string $userId): ?PendingRequest
    {
        $request = $this->read($id);
        if ($request === null || ($request->userId !== null && $request->userId !== $userId)) {
            return null;
        }
        if ($request->userId === null) {
            $request = $request->forUser($userId);
            Cache::put(self::key($id), $request->toArray(), self::TTL_SECONDS);
        }

        return $request;
    }

    /** Takes the request out for a decision by this user (only once). */
    public function take(string $id, string $userId): ?PendingRequest
    {
        $request = $this->claim($id, $userId);
        if ($request === null) {
            return null;
        }
        $data = Cache::pull(self::key($id));

        return is_array($data) ? $request : null;
    }

    private function read(string $id): ?PendingRequest
    {
        $data = Cache::get(self::key($id));

        return is_array($data) ? PendingRequest::fromArray($data) : null;
    }

    private static function key(string $id): string
    {
        return 'ai-connector:request:'.hash('sha256', $id);
    }
}
