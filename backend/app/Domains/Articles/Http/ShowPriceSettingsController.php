<?php

namespace App\Domains\Articles\Http;

use App\Domains\Suppliers\SupplierDirectory;
use Illuminate\Http\JsonResponse;

/**
 * The price settings: default factor, rounding and the factors per category and supplier.
 */
final class ShowPriceSettingsController
{
    public function __invoke(SupplierDirectory $suppliers): JsonResponse
    {
        return new JsonResponse(PriceSettingsData::make($suppliers));
    }
}
