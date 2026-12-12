<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Webshop\ShippingSettings;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/shipping: the shipping methods, rates per country and lead times of the shop (ADR 0123).
 */
final class ShowShippingController
{
    public function __invoke(ShippingSettings $shipping): JsonResponse
    {
        return new JsonResponse(['shipping' => $shipping->config()]);
    }
}
