<?php

namespace App\Domains\Stock\Freight\Http;

use App\Domains\Stock\Freight\FreightSetup;
use Illuminate\Http\JsonResponse;

/**
 * The freight setting: default percentage and the freight units with their loading metres.
 */
final class ShowFreightSettingsController
{
    public function __invoke(FreightSetup $setup): JsonResponse
    {
        return new JsonResponse($setup->view());
    }
}
