<?php

namespace App\Domains\PriceAgreements;

use App\Domains\Articles\ArticleDirectory;

/**
 * Loads the Prijsafspraken of a business customer from the database into CustomerPriceRules (ADR 0150). The entry
 * point for every place that prices for a customer: webshop, quotes, orders and the MCP tool prijs_voor_klant.
 * Three small queries per customer (categories, group rules, agreements); nothing per article.
 */
final class PriceAgreementDirectory
{
    public function __construct(private readonly ArticleDirectory $articles) {}

    /**
     * The rules of one customer. Agreements whose valid-until day lies before today no longer apply.
     *
     * @param  string  $today  Y-m-d in Europe/Amsterdam
     */
    public function rulesFor(?string $customerId, ?string $priceGroupId, string $today): CustomerPriceRules
    {
        $groupRules = [];
        if ($priceGroupId !== null) {
            foreach (PriceGroupRule::query()->select(['category_id', 'adjustment_bp'])->where('price_group_id', $priceGroupId)->get() as $rule) {
                $groupRules[$rule->category_id] = $rule->adjustment_bp;
            }
        }

        $byCategory = [];
        $byArticle = [];
        if ($customerId !== null) {
            $agreements = CustomerPriceAgreement::query()->select(CustomerPriceAgreement::RULE_COLUMNS)
                ->where('customer_id', $customerId)
                ->where(fn ($query) => $query->whereNull('valid_until')->orWhere('valid_until', '>=', $today))
                // The newest agreement wins when two lines target the same category or article.
                ->orderBy('created_at')->orderBy('id')
                ->get();
            foreach ($agreements as $agreement) {
                $adjustment = $agreement->adjustment();
                if ($adjustment === null) {
                    continue;
                }
                if ($agreement->article_id !== null) {
                    $byArticle[$agreement->article_id] = ['adjustment' => $adjustment, 'id' => $agreement->id];
                } elseif ($agreement->category_id !== null) {
                    $byCategory[$agreement->category_id] = ['adjustment' => $adjustment, 'id' => $agreement->id];
                }
            }
        }

        if ($groupRules === [] && $byCategory === [] && $byArticle === []) {
            return CustomerPriceRules::none();
        }
        $categories = ($groupRules === [] && $byCategory === []) ? [] : $this->articles->categories();

        return new CustomerPriceRules($categories, $groupRules, $byCategory, $byArticle);
    }
}
