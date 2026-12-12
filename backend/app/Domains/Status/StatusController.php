<?php

namespace App\Domains\Status;

use Illuminate\Http\JsonResponse;

/**
 * Public liveness and version endpoint for the SPA and monitoring.
 * Reveals nothing beyond the application version.
 */
final class StatusController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'status' => 'ok',
            'version' => config()->string('app.version'),
        ]);
    }
}
