<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Orderpick\Dpd\DpdSettings;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/admin/dpd: the DPD connection (never the password, only whether it is set and what is missing).
 */
final class ShowDpdController
{
    public function __invoke(DpdSettings $settings): JsonResponse
    {
        return new JsonResponse(['dpd' => $settings->view()]);
    }
}
