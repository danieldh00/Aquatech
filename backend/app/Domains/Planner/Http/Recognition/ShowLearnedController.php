<?php

namespace App\Domains\Planner\Http\Recognition;

use App\Domains\Planner\Recognition\PlanRecognitions;
use Illuminate\Http\JsonResponse;

/**
 * The colours the organisation learned from recognised and approved plans, for the local recognition in the browser.
 */
final class ShowLearnedController
{
    public function __invoke(PlanRecognitions $recognitions): JsonResponse
    {
        $learned = $recognitions->learned();

        return new JsonResponse([...$learned, 'bins' => (object) $learned['bins']], 200, ['Cache-Control' => 'no-store']);
    }
}
