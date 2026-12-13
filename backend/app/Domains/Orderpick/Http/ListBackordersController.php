<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\Picking;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/orderpick/backorders: open lines of partly shipped orders (TAK-0023). Right `voorraad`, no prices.
 */
final class ListBackordersController
{
    public function __invoke(Picking $picking): JsonResponse
    {
        return new JsonResponse($picking->backorders(), 200, ['Cache-Control' => 'no-store']);
    }
}
