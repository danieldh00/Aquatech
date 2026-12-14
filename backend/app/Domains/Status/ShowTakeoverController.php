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
        // `counts` is always a JSON object: an empty PHP array would encode as `[]`, which the screen rejects.
        $steps = array_map(static fn (array $step): array => [...$step, 'counts' => (object) $step['counts']], $takeover->steps());

        return new JsonResponse(['steps' => $steps]);
    }
}
