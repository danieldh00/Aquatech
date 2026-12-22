<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\ReturnOptions;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/webshop/return-settings: the cooling-off period of private customers.
 */
final class ShowReturnOptionsController
{
    public function __invoke(ReturnOptions $options): JsonResponse
    {
        return new JsonResponse(['returns' => $options->all()], 200, ['Cache-Control' => 'no-store']);
    }
}
