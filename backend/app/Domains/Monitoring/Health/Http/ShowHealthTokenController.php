<?php

namespace App\Domains\Monitoring\Health\Http;

use App\Domains\Monitoring\Health\HealthToken;
use Illuminate\Http\JsonResponse;

/** GET /api/admin/health-token: whether a health API token is set and since when; never the token or its hash. */
final class ShowHealthTokenController
{
    public function __invoke(HealthToken $token): JsonResponse
    {
        return new JsonResponse($token->status(), 200, ['Cache-Control' => 'no-store']);
    }
}
