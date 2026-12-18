<?php

namespace App\Domains\Settings\Legacy;

use App\Domains\Articles\DeliveryRules;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\CategoryDiscount;
use App\Domains\Webshop\DeliveryTerms;
use Illuminate\Support\Facades\DB;

/**
 * Takes the old category rules over that hang on a slug of the old webshop menu (TAK-0098): business discounts per
 * category (`categoryDiscounts`, ADR 0122) and delivery methods per category (`deliveryRules`, ADR 0093). Each slug is
 * matched to an own article category by LegacyMenuCategories. Only when nothing is set here yet, so a rule changed in
 * this app is never overwritten and a second run changes nothing. Every slug that does not match is reported.
 */
final class LegacyCategoryRules
{
    public const string TAKEN = 'overgenomen';

    public const string ALREADY_SET = 'al ingesteld';

    public const string INVALID = 'ongeldig';

    public function __construct(private readonly Settings $settings) {}

    /**
     * Business discounts per category: one row of `shop_category_discounts` per matched category.
     *
     * @param  mixed  $old  the old value of `categoryDiscounts`
     * @return array{outcome: string|null, taken: int, skipped: list<string>} outcome null when the old app had no rules
     */
    public function discounts(mixed $old, LegacyMenuCategories $categories, bool $dryRun): array
    {
        $entries = is_array($old) && is_array($old['rules'] ?? null) ? $old['rules'] : [];
        if ($entries === []) {
            return ['outcome' => null, 'taken' => 0, 'skipped' => []];
        }
        if (CategoryDiscount::query()->exists()) {
            return ['outcome' => self::ALREADY_SET, 'taken' => 0, 'skipped' => []];
        }
        $discounts = [];
        $skipped = [];
        foreach ($entries as $entry) {
            $slug = is_array($entry) && is_string($entry['categorySlug'] ?? null) ? $entry['categorySlug'] : '';
            $categoryId = $categories->categoryOf($slug);
            $percent = is_array($entry) && is_numeric($entry['discountPct'] ?? null) ? (float) $entry['discountPct'] : 0.0;
            $basisPoints = (int) round($percent * 100);
            if ($categoryId === null || $basisPoints < 1 || $basisPoints > CategoryDiscount::MAX_BP || isset($discounts[$categoryId])) {
                $skipped[] = $slug;

                continue;
            }
            $discounts[$categoryId] = $basisPoints;
        }
        if ($discounts === []) {
            return ['outcome' => self::INVALID, 'taken' => 0, 'skipped' => $skipped];
        }
        if (! $dryRun) {
            DB::transaction(function () use ($discounts): void {
                foreach ($discounts as $categoryId => $basisPoints) {
                    (new CategoryDiscount)->forceFill(['category_id' => $categoryId, 'discount_bp' => $basisPoints])->save();
                }
            });
        }

        return ['outcome' => self::TAKEN, 'taken' => count($discounts), 'skipped' => $skipped];
    }

    /**
     * Delivery methods per category, stored in the setting `deliveryRules` with the own category id.
     *
     * @param  mixed  $old  the old value of `deliveryRules`
     * @return array{outcome: string|null, taken: int, skipped: list<string>} outcome null when the old app had no rules
     */
    public function delivery(mixed $old, LegacyMenuCategories $categories, bool $dryRun): array
    {
        $entries = is_array($old) && is_array($old['categories'] ?? null) ? $old['categories'] : [];
        if ($entries === []) {
            return ['outcome' => null, 'taken' => 0, 'skipped' => []];
        }
        if ($this->settings->isStored(DeliveryTerms::SETTING)) {
            return ['outcome' => self::ALREADY_SET, 'taken' => 0, 'skipped' => []];
        }
        $rulesByCategory = [];
        $skipped = [];
        foreach ($entries as $entry) {
            $slug = is_array($entry) && is_string($entry['categorySlug'] ?? null) ? $entry['categorySlug'] : '';
            $categoryId = $categories->categoryOf($slug);
            $rules = DeliveryRules::clean(is_array($entry) ? ($entry['rules'] ?? null) : null);
            if ($categoryId === null || $rules === [] || isset($rulesByCategory[$categoryId]) || count($rulesByCategory) >= DeliveryTerms::MAX_CATEGORIES) {
                $skipped[] = $slug;

                continue;
            }
            $rulesByCategory[$categoryId] = ['category_id' => $categoryId, 'rules' => $rules];
        }
        if ($rulesByCategory === []) {
            return ['outcome' => self::INVALID, 'taken' => 0, 'skipped' => $skipped];
        }
        if (! $dryRun) {
            $this->settings->set(DeliveryTerms::SETTING, ['categories' => array_values($rulesByCategory)]);
        }

        return ['outcome' => self::TAKEN, 'taken' => count($rulesByCategory), 'skipped' => $skipped];
    }
}
