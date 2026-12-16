<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Articles\PurchasePrices;
use App\Domains\Audit\AuditLog;
use App\Domains\Purchasing\PriceListImport;
use App\Domains\Purchasing\PurchasingText;
use App\Domains\Purchasing\SupplierPriceHistory;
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

        // A price that took effect later is the current one: a back-dated price would overwrite it and break the history.
        $newest = SupplierPriceHistory::query()->where('article_id', $article)->where('supplier_id', $supplierId)->max('effective_on');
        if (is_string($newest) && $request->effectiveOn() < substr($newest, 0, 10)) {
            throw ValidationException::withMessages(['effective_on' => [PurchasingText::get('price_entry.older_than_current', ['date' => substr($newest, 0, 10)])]]);
        }

        $outcome = $prices->enterPrice($article, $supplierId, $request->integer('cost_price_cents'), $request->grossCents(), $request->discountPct(), $request->effectiveOn(), $actor->id);
        $audit->record('purchasing.price_entered', $actor->id, ['article' => $found['code'], 'effective_on' => $request->effectiveOn(), 'result' => $outcome]);

        return new JsonResponse(['result' => $outcome, 'effective_on' => $request->effectiveOn()], 201);
    }
}
