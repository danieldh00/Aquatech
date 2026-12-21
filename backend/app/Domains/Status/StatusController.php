<?php

namespace App\Domains\Status;

use Illuminate\Http\JsonResponse;

/**
 * Public liveness endpoint for the SPA and monitoring. Reveals nothing: no version and no commit (Melding: TAK-0307);
 * the release number is on /api/release (signed in) and the secured /health (Melding: TAK-0314).
 */
final class StatusController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'status' => 'ok',
        ]);
    }
}
