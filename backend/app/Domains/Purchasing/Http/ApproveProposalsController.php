<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\AutoProposals;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Approves proposal orders: each is placed on its own; failures are reported per order.
 */
final class ApproveProposalsController
{
    public function __invoke(IdListRequest $request, AutoProposals $proposals, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $outcome = $proposals->approve($request->ids('ids') ?? []);
        foreach ($outcome['placed'] as $placed) {
            $audit->record('purchasing.order_placed', $actor->id, ['order' => $placed['number'], 'proposal' => true]);
        }

        return new JsonResponse($outcome);
    }
}
