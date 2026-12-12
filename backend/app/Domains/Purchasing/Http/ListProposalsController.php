<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Purchasing\ProposalDismissal;
use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Http\JsonResponse;

/**
 * The automatic proposals: the proposal orders with their lines and the dismissed articles.
 */
final class ListProposalsController
{
    public function __invoke(OrderData $data, PurchasePrices $articles): JsonResponse
    {
        $orders = [];
        foreach (PurchaseOrder::query()->where('status', PurchaseOrder::CONCEPT)->where('origin', PurchaseOrder::PROPOSAL)->orderBy('created_at')->orderBy('number')->get() as $order) {
            $orders[] = $data->detail($order);
        }
        $dismissals = ProposalDismissal::query()->select(['article_id', 'dismissed_at'])->get();
        $facts = $articles->articles($dismissals->pluck('article_id')->map(fn (mixed $id): string => (string) $id)->all());
        $dismissed = [];
        foreach ($dismissals as $dismissal) {
            $dismissed[] = [
                'article_id' => $dismissal->article_id,
                'code' => $facts[$dismissal->article_id]['code'] ?? '',
                'name' => $facts[$dismissal->article_id]['name'] ?? '',
                'dismissed_at' => $dismissal->dismissed_at->toIso8601String(),
            ];
        }
        usort($dismissed, fn (array $left, array $right): int => strcmp($left['code'], $right['code']));

        return new JsonResponse(['orders' => $orders, 'dismissed' => $dismissed]);
    }
}
