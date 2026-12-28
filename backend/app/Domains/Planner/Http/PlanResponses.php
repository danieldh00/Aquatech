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

    /** Someone else (or the same user on another device) saved the plan after this drawing was opened. */
    public static function changed(): JsonResponse
    {
        return new JsonResponse(['message' => 'Dit plan is intussen ergens anders gewijzigd.', 'code' => 'plan_changed'], 409);
    }

    /** The plan changed after the reviewer opened it: nobody checked what is stored now. */
    public static function changedDuringReview(): JsonResponse
    {
        return new JsonResponse(['message' => 'Dit plan is intussen gewijzigd, bekijk het opnieuw.', 'code' => 'plan_changed'], 409);
    }

    /** A quote or work order needs the zones and the drawing of this plan. */
    public static function inUse(): JsonResponse
    {
        return new JsonResponse(['message' => 'Dit plan is niet gewist: er hangt nog een offerte of werkorder aan.', 'code' => 'plan_in_use'], 409);
    }
}
