<?php

namespace App\Domains\Status;

use Illuminate\Http\JsonResponse;

/**
 * Progress of the automatic take-over from the old app at the first start, per step and in order. Counts only,
 * never data from the old app.
 */
final class ShowTakeoverController
{
    public function __invoke(Takeover $takeover): JsonResponse
    {
        return new JsonResponse(['steps' => $takeover->steps()]);
    }
}
