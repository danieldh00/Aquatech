<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Settings\Modules;
use App\Domains\Webshop\MeasurementSettings;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/measurement: the Google Analytics and Clarity IDs and whether their modules are on.
 */
final class ShowMeasurementController
{
    public function __invoke(MeasurementSettings $measurement, Modules $modules): JsonResponse
    {
        return new JsonResponse(['measurement' => [...$measurement->ids(), 'analytics_on' => $modules->isOn('webshop-analytics'), 'clarity_on' => $modules->isOn('webshop-clarity')]]);
    }
}
