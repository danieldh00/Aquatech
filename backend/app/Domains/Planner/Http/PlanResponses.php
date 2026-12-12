<?php

namespace App\Domains\Planner\Http;

use Illuminate\Http\JsonResponse;

/**
 * The fixed answers of the plan routes.
 */
final class PlanResponses
{
    /** A plan that does not exist or that this user may not see: the same answer, so nobody learns which ones exist. */
    public static function notFound(): JsonResponse
    {
        return new JsonResponse(['message' => 'Plan niet gevonden.', 'code' => 'not_found'], 404);
    }
}
