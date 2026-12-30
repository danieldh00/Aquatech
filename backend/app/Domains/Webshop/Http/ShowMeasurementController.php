<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\MeasurementSettings;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/measurement: the measurement and advertising IDs of the shop and whether their modules are on.
 */
final class ShowMeasurementController
{
    public function __invoke(MeasurementSettings $measurement): JsonResponse
    {
        return new JsonResponse(['measurement' => $measurement->overview()]);
    }
}
