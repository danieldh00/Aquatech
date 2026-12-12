<?php

namespace App\Domains\AiConnector\Http;

use Illuminate\Http\JsonResponse;

/**
 * Answers of the OAuth endpoints for AI apps: never cached, errors in the OAuth form (RFC 6749, 5.2).
 */
final class OAuthError
{
    public const array NO_STORE = ['Cache-Control' => 'no-store', 'Pragma' => 'no-cache'];

    public static function json(int $status, string $error, string $description): JsonResponse
    {
        return new JsonResponse(['error' => $error, 'error_description' => $description], $status, self::NO_STORE);
    }
}
