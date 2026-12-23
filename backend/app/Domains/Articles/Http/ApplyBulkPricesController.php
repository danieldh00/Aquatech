<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Bulk\BulkPrices;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Applies a bulk price change. The plan is made again on the server from the same input, so what changes is exactly
 * what the preview showed; when the prices changed since the preview (`basis`) nothing is written (409).
 */
final class ApplyBulkPricesController
{
    public function __invoke(BulkPricesRequest $request, BulkPrices $prices, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $result = $prices->apply($request->ids(), $request->changes(), $actor->id, $request->costEffectiveOn(), $request->basis());
        if ($result === null) {
            return new JsonResponse(['message' => ArticleText::get('bulkprice_changed'), 'code' => 'prices_changed'], 409);
        }
        $done = $result['done'];
        $audit->record('articles.bulk_prices', $actor->id, ['fields' => implode(',', array_keys($request->changes())), 'done' => $done, 'effective_on' => $request->costEffectiveOn()]);

        return new JsonResponse(['done' => $done, 'scheduled' => BulkPrices::isLater($request->costEffectiveOn()), 'skipped' => $result['skipped']]);
    }
}
