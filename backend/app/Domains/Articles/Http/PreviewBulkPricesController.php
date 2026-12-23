<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Bulk\BulkPrices;
use Illuminate\Http\JsonResponse;

/**
 * The preview of a bulk price change: how many articles change, old and new values (the first rows) and the warning
 * for articles whose factor differs from the rest. Nothing is written.
 */
final class PreviewBulkPricesController
{
    public function __invoke(BulkPricesRequest $request, BulkPrices $prices): JsonResponse
    {
        $plans = $prices->plan($request->ids(), $request->changes(), $request->costEffectiveOn());
        $changing = 0;
        $skipped = 0;
        $rows = [];
        foreach ($plans as $plan) {
            $skip = $plan['skip'];
            if ($skip !== null) {
                $skipped++;
            } elseif ($plan['patch'] !== []) {
                $changing++;
            }
            if (count($rows) < BulkPrices::PREVIEW_ROWS) {
                $rows[] = ['id' => $plan['article']->id, 'code' => $plan['article']->code, 'name' => $plan['article']->name, 'before' => $plan['before'], 'after' => $plan['after'], 'skip' => $skip];
            }
        }

        return new JsonResponse([
            'changing' => $changing,
            'skipped' => $skipped,
            'cost_effective_on' => $request->costEffectiveOn(),
            'scheduled' => BulkPrices::isLater($request->costEffectiveOn()),
            'unknown' => count($request->ids()) - count($plans),
            'basis' => BulkPrices::basis($plans),
            'rows' => $rows,
            'deviating' => BulkPrices::deviating($plans),
        ]);
    }
}
