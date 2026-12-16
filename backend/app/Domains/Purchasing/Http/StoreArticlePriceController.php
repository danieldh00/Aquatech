<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PriceListImport;
use App\Domains\Purchasing\PurchasingText;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Adds a purchase price with an effective date to an article at one of its suppliers (TAK-0065): today or earlier
 * takes effect at once (the sale price follows the price factor as for a price list), a later date waits like a price
 * from a list with an effective date.
 */
final class StoreArticlePriceController
{
    public function __invoke(ArticlePriceRequest $request, string $article, PurchasePrices $articles, PriceListImport $prices, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = $articles->articles([$article])[$article] ?? null;
        abort_if($found === null, 404);
        if ($found['archived'] || $found['is_group']) {
            throw ValidationException::withMessages(['article' => [PurchasingText::get('price_entry.article_not_possible')]]);
        }
        $supplierId = $request->string('supplier_id')->value();
        $linked = $articles->supplierLinks([$article])[$article] ?? [];
        if (! in_array($supplierId, array_column($linked, 'supplier_id'), true)) {
            throw ValidationException::withMessages(['supplier_id' => [PurchasingText::get('price_entry.not_linked')]]);
        }

        $outcome = $prices->enterPrice($article, $supplierId, $request->integer('cost_price_cents'), $request->grossCents(), $request->discountPct(), $request->effectiveOn(), $actor->id);
        $audit->record('purchasing.price_entered', $actor->id, ['article' => $found['code'], 'effective_on' => $request->effectiveOn(), 'result' => $outcome]);

        return new JsonResponse(['result' => $outcome, 'effective_on' => $request->effectiveOn()], 201);
    }
}
