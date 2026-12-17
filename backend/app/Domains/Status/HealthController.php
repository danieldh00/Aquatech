<?php

namespace App\Domains\Status;

use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/health (Melding: TAK-0183): the public health answer the old app gave at this address, now from this app,
 * so no request needs the old app anymore. Same shape: ok, the release version (from the release notes, as the shop
 * pages show it) and whether maintenance mode is on. Reveals nothing else.
 */
final class HealthController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse([
            'ok' => true,
            'version' => ShopModelSource::version(),
            'maintenance' => app()->isDownForMaintenance(),
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
