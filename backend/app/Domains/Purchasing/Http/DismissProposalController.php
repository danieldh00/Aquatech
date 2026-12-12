<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\AutoProposals;
use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Takes articles (or the whole proposal) out of an automatic proposal; they stay out until restored or until their
 * stock is back at the minimum.
 */
final class DismissProposalController
{
    public function __invoke(IdListRequest $request, PurchaseOrder $order, AutoProposals $proposals, OrderData $data, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $articleIds = $request->ids('article_ids');
        $left = $proposals->dismiss($order, $articleIds);
        $audit->record('purchasing.proposal_dismissed', $actor->id, ['order' => $order->number, 'articles' => $articleIds === null ? 'alle' : count($articleIds)]);

        return new JsonResponse(['order' => $left === null ? null : $data->detail($left), 'removed' => $left === null]);
    }
}
