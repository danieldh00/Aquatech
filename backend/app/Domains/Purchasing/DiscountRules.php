<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;
use Illuminate\Support\Facades\DB;

/**
 * Purchase discount rules of a supplier per article or category (ADR 0127): read for a price list and replaced as a
 * whole from the supplier screen.
 */
final class DiscountRules
{
    /** At most this many rules per supplier: enough for a full category tree with exceptions. */
    public const int MAX_RULES = 500;

    public function __construct(private readonly PurchasePrices $articles) {}

    /**
     * The rules of a supplier in basis points (12.5% = 1250), per article id and per category id.
     *
     * @return array{articles: array<string, int>, categories: array<string, int>}
     */
    public function basisPoints(string $supplierId): array
    {
        $rules = ['articles' => [], 'categories' => []];
        foreach ($this->rowsOf($supplierId) as $rule) {
            $points = (int) round((float) $rule->discount_pct * 100);
            if ($rule->article_id !== null) {
                $rules['articles'][$rule->article_id] = $points;
            } elseif ($rule->category_id !== null) {
                $rules['categories'][$rule->category_id] = $points;
            }
        }

        return $rules;
    }

    /**
     * The rules of a supplier for the screen.
     *
     * @return list<array{article_id: string|null, article_code: string|null, article_name: string|null, category_id: string|null, discount_pct: string}>
     */
    public function list(string $supplierId): array
    {
        $rows = $this->rowsOf($supplierId);
        $articleIds = [];
        foreach ($rows as $rule) {
            if ($rule->article_id !== null) {
                $articleIds[] = $rule->article_id;
            }
        }
        $facts = $this->articles->articles($articleIds);
        $list = [];
        foreach ($rows as $rule) {
            $article = $rule->article_id !== null ? ($facts[$rule->article_id] ?? null) : null;
            $list[] = [
                'article_id' => $rule->article_id, 'article_code' => $article['code'] ?? null, 'article_name' => $article['name'] ?? null,
                'category_id' => $rule->category_id, 'discount_pct' => (string) $rule->discount_pct,
            ];
        }

        return $list;
    }

    /**
     * Replaces all rules of a supplier at once. Each article and category at most once (the last one counts).
     *
     * @param  list<array{article_id: string|null, category_id: string|null, discount_pct: string}>  $rules
     */
    public function replace(string $supplierId, array $rules): void
    {
        $unique = [];
        foreach ($rules as $rule) {
            $key = $rule['article_id'] !== null ? 'a:'.$rule['article_id'] : 'c:'.$rule['category_id'];
            $unique[$key] = $rule;
        }
        DB::transaction(function () use ($supplierId, $unique): void {
            SupplierDiscountRule::query()->where('supplier_id', $supplierId)->delete();
            foreach ($unique as $rule) {
                SupplierDiscountRule::query()->create([
                    'supplier_id' => $supplierId, 'article_id' => $rule['article_id'], 'category_id' => $rule['category_id'], 'discount_pct' => $rule['discount_pct'],
                ]);
            }
        });
    }

    /**
     * @return list<SupplierDiscountRule>
     */
    private function rowsOf(string $supplierId): array
    {
        return array_values(SupplierDiscountRule::query()->select(['id', 'article_id', 'category_id', 'discount_pct', 'created_at'])
            ->where('supplier_id', $supplierId)->orderBy('created_at')->orderBy('id')->get()->all());
    }
}
