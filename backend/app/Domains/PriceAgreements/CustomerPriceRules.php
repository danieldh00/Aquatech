<?php

namespace App\Domains\PriceAgreements;

/**
 * The Prijsafspraken of one business customer (ADR 0150), built once per request, and the priority rule that picks
 * the winning rule for an article. Most specific wins and rules never add up:
 * customer+article > customer+category (deepest) > own business price of the article > price group+category
 * (deepest) > normal price. "Geen klantkorting" on the article skips a percentage discount of a category rule
 * (customer or group); a surcharge still applies and an article agreement always applies.
 * On a Handel quote (ADR 0172) a surcharge does not count: the rule is skipped and the next level decides.
 */
final readonly class CustomerPriceRules
{
    /** Categories have three levels; the counter guards against a loop in broken data. */
    private const int MAX_STEPS = 6;

    /**
     * @param  array<string, array{parent_id: string|null}>  $categories  every category by id
     * @param  array<string, int>  $groupRules  signed basis points by category id, of the customer's price group
     * @param  array<string, array{adjustment: Adjustment, id: string}>  $categoryAgreements  by category id, only valid ones
     * @param  array<string, array{adjustment: Adjustment, id: string}>  $articleAgreements  by article id, only valid ones
     */
    public function __construct(
        private array $categories = [],
        private array $groupRules = [],
        private array $categoryAgreements = [],
        private array $articleAgreements = [],
    ) {}

    /** Rules of a customer without group or agreements: only the own business price of an article applies. */
    public static function none(): self
    {
        return new self;
    }

    /**
     * The winning rule for an article.
     *
     * @param  int|null  $businessPriceCents  the own business price of the article, if it has one
     * @param  bool  $withSurcharge  false = rules that raise the price are skipped
     */
    public function resolve(string $articleId, ?string $categoryId, bool $noCustomerDiscount, ?int $businessPriceCents, bool $withSurcharge = true): Resolution
    {
        if (isset($this->articleAgreements[$articleId]) && ($withSurcharge || ! $this->articleAgreements[$articleId]['adjustment']->isSurcharge())) {
            $agreement = $this->articleAgreements[$articleId];

            return new Resolution(Resolution::CUSTOMER_ARTICLE, $agreement['adjustment'], null, $agreement['id']);
        }

        [$categoryOf, $agreement] = $this->deepest($categoryId, $this->categoryAgreements);
        if ($agreement !== null && ! ($noCustomerDiscount && $agreement['adjustment']->isPercentDiscount()) && ($withSurcharge || ! $agreement['adjustment']->isSurcharge())) {
            return new Resolution(Resolution::CUSTOMER_CATEGORY, $agreement['adjustment'], $categoryOf, $agreement['id']);
        }

        if ($businessPriceCents !== null) {
            return new Resolution(Resolution::BUSINESS_PRICE, Adjustment::net($businessPriceCents));
        }

        [$categoryOf, $basisPoints] = $this->deepest($categoryId, $this->groupRules);
        if ($basisPoints !== null && ! ($noCustomerDiscount && $basisPoints < 0) && ($withSurcharge || $basisPoints <= 0)) {
            return new Resolution(Resolution::GROUP, Adjustment::percent($basisPoints), $categoryOf);
        }

        return Resolution::normal();
    }

    /**
     * The value set on the deepest category, walking up from the article's own category.
     *
     * @template T
     *
     * @param  array<string, T>  $values
     * @return array{0: string|null, 1: T|null}
     */
    private function deepest(?string $categoryId, array $values): array
    {
        if ($values === []) {
            return [null, null];
        }
        for ($current = $categoryId, $steps = 0; $current !== null && $steps < self::MAX_STEPS; $steps++) {
            if (array_key_exists($current, $values)) {
                return [$current, $values[$current]];
            }
            $current = $this->categories[$current]['parent_id'] ?? null;
        }

        return [null, null];
    }
}
