<?php

namespace App\Domains\Status;

use App\Domains\Webshop\Storefront\Models\ShopModelSource;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/release: the release the server runs, for signed-in users only (Melding: TAK-0314). The mobile app compares
 * it to update itself. It replaces the public /api/health, which now is the secured health API; /api/status stays
 * without a version (Melding: TAK-0307).
 */
final class ReleaseController
{
    public function __invoke(): JsonResponse
    {
        return new JsonResponse(['version' => ShopModelSource::version()], 200, ['Cache-Control' => 'no-store']);
    }
}
