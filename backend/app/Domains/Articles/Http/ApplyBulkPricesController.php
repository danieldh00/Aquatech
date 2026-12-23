<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Bulk\BulkPrices;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Applies a bulk price change. The plan is made again on the server from the same input, so what changes is exactly
 * what the preview showed (for the same data); the sale price of articles on a factor follows by itself.
 */
final class ApplyBulkPricesController
{
    public function __invoke(BulkPricesRequest $request, BulkPrices $prices, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $plans = $prices->plan($request->ids(), $request->changes(), $request->costEffectiveOn());
        $done = $prices->commit($plans, $actor->id, $request->costEffectiveOn());
        $audit->record('articles.bulk_prices', $actor->id, ['fields' => implode(',', array_keys($request->changes())), 'done' => $done, 'effective_on' => $request->costEffectiveOn()]);

        return new JsonResponse(['done' => $done, 'scheduled' => BulkPrices::isLater($request->costEffectiveOn()), 'skipped' => count(array_filter($plans, static fn (array $plan): bool => $plan['skip'] !== null))]);
    }
}
