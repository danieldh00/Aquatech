<?php

namespace App\Domains\Planner\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Planner\PlanStore;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Offers a plan for review, with an optional question for the installer.
 */
final class RequestReviewController
{
    public function __invoke(RequestReviewRequest $request, string $plan, PlanStore $plans, AuditLog $audit): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $question = $request->input('question');
        $review = $plans->requestReview($user, $plan, is_string($question) ? trim($question) : '');
        if ($review === null) {
            return PlanResponses::notFound();
        }
        $audit->record('plan_ter_controle', $user->id, ['plan' => $plan]);

        return new JsonResponse(['review' => $review]);
    }
}
