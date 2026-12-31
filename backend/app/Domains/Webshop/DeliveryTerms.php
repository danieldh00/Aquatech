<?php

namespace App\Domains\Webshop;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\DeliveryRules;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\Checkout\ShippingQuote;

/**
 * Delivery methods and lead times per article for the shop (ADR 0093), as in the old app (delivery-rules.js,
 * delivery-times.js). The rules that apply: the article's own, otherwise those of its article group, otherwise those
 * of the deepest category with rules (setting `deliveryRules`), otherwise none. The lead time itself the shop computes
 * from these facts and the delivery method (always indicative).
 *
 * @phpstan-import-type DeliveryRule from DeliveryRules
 *
 * @phpstan-type ArticleDelivery array{rules: list<DeliveryRule>, lead_days: array{min: int, max: int}|null, supplier_lead_days: int|null, expected_on: string|null}
 */
final class DeliveryTerms
{
    public const string SETTING = 'deliveryRules';

    /** Highest number of categories with rules (as in the old app). */
    public const int MAX_CATEGORIES = 200;

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly Settings $settings,
        private readonly IncomingDeliveries $incoming,
    ) {}

    /**
     * The stored rules per category id; categories without valid rules are left out.
     *
     * @return array<string, list<DeliveryRule>>
     */
    public function categoryRules(): array
    {
        $stored = $this->settings->array(self::SETTING);
        $byCategory = [];
        foreach (is_array($stored['categories'] ?? null) ? $stored['categories'] : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['category_id'] ?? null)) {
                continue;
            }
            $rules = DeliveryRules::clean($entry['rules'] ?? null);
            if ($rules !== []) {
                $byCategory[$entry['category_id']] = $rules;
            }
        }

        return $byCategory;
    }

    /**
     * Replaces the rules per category.
     *
     * @param  array<string, list<DeliveryRule>>  $byCategory
     */
    public function saveCategoryRules(array $byCategory): void
    {
        $categories = [];
        foreach ($byCategory as $categoryId => $rules) {
            if ($rules !== []) {
                $categories[] = ['category_id' => $categoryId, 'rules' => $rules];
            }
        }
        $this->settings->set(self::SETTING, ['categories' => $categories]);
    }

    /**
     * The delivery terms of these articles: the rules that apply, the own lead time, the supplier's lead time and the
     * expected date of an open purchase order. Every asked article that exists is in the answer.
     *
     * @param  list<string>  $articleIds
     * @return array<string, ArticleDelivery>
     */
    public function forArticles(array $articleIds): array
    {
        if ($articleIds === []) {
            return [];
        }
        $terms = $this->articles->deliveryTerms($articleIds);
        $byCategory = $this->categoryRules();
        $parents = [];
        if ($byCategory !== []) {
            foreach ($this->articles->categories() as $id => $category) {
                $parents[$id] = $category['parent_id'];
            }
        }
        $expected = $this->incoming->expectedOn(array_keys($terms));
        $out = [];
        foreach ($terms as $id => $term) {
            $out[$id] = [
                'rules' => $term['rules'] !== [] ? $term['rules'] : self::categoryRulesOf($term['category_id'], $byCategory, $parents),
                'lead_days' => $term['lead_days'],
                'supplier_lead_days' => $term['supplier_lead_days'],
                'expected_on' => $expected[$id] ?? null,
            ];
        }

        return $out;
    }

    /**
     * The own lead time of these articles as the customer reads it ("Leverbaar in 5-10 werkdagen"), for goods still to
     * deliver without an expected date (Melding: TAK-0633). Articles without an own lead time are left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, string>
     */
    public function leadSentences(array $articleIds): array
    {
        $sentences = [];
        foreach ($this->articles->deliveryTerms($articleIds) as $id => $term) {
            // Zero days says nothing about goods that are not there.
            if ($term['lead_days'] !== null && $term['lead_days']['max'] > 0) {
                $sentences[$id] = ShippingQuote::leadSentence($term['lead_days']);
            }
        }

        return $sentences;
    }

    /**
     * The methods a cart cannot be delivered with. A method is allowed when, for every line with rules, the method
     * itself is allowed at that quantity or is heavier than everything allowed for that line (the heaviest method
     * takes the whole order along). A line whose quantity matches no rule blocks every method; pickup is never blocked.
     *
     * @param  list<array{qty: int, rules: list<DeliveryRule>}>  $lines  quantity in the base unit
     * @return list<string>
     */
    public static function blockedMethods(array $lines): array
    {
        $blocked = [];
        foreach ($lines as $line) {
            if ($line['rules'] === []) {
                continue;
            }
            $allowed = [];
            foreach ($line['rules'] as $rule) {
                if ($line['qty'] >= $rule['min_qty'] && ($rule['max_qty'] === null || $line['qty'] <= $rule['max_qty'])) {
                    $allowed[$rule['method']] = true;
                }
            }
            if ($allowed === []) {
                return DeliveryRules::METHODS;
            }
            $heaviest = max(array_map(static fn (string $method): int => (int) array_search($method, DeliveryRules::METHODS, true), array_keys($allowed)));
            foreach (DeliveryRules::METHODS as $rank => $method) {
                if (! isset($allowed[$method]) && $rank <= $heaviest) {
                    $blocked[$method] = true;
                }
            }
        }

        return array_values(array_filter(DeliveryRules::METHODS, static fn (string $method): bool => isset($blocked[$method])));
    }

    /**
     * The rules of the deepest category with rules, walking up from this category.
     *
     * @param  array<string, list<DeliveryRule>>  $byCategory
     * @param  array<string, string|null>  $parents
     * @return list<DeliveryRule>
     */
    private static function categoryRulesOf(?string $categoryId, array $byCategory, array $parents): array
    {
        // A few levels at most; the counter guards against a loop in broken data.
        for ($current = $categoryId, $steps = 0; $current !== null && $steps < 12; $steps++) {
            if (isset($byCategory[$current])) {
                return $byCategory[$current];
            }
            $current = $parents[$current] ?? null;
        }

        return [];
    }
}
