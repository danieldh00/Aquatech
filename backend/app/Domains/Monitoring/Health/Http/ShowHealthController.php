<?php

namespace App\Domains\Monitoring\Health\Http;

use App\Domains\Monitoring\Health\HealthChecks;
use Illuminate\Http\JsonResponse;

/**
 * GET /health (nginx hands it to /api/health), contract v1 (Melding: TAK-0314): overall status, release version and
 * the checks. Always 200, also when the status is `down`, so no proxy replaces the body.
 */
final class ShowHealthController
{
    public function __invoke(HealthChecks $checks): JsonResponse
    {
        return new JsonResponse($checks->run(), 200, ['Cache-Control' => 'no-store']);
    }
}
