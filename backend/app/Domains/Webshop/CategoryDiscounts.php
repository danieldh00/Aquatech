<?php

namespace App\Domains\Webshop;

/**
 * Finds the category discount of an article: the deepest category, walking up from the article's own category, that
 * has a discount. Built once per request from the categories and the discounts.
 */
final readonly class CategoryDiscounts
{
    /**
     * @param  array<string, array{parent_id: string|null}>  $categories
     * @param  array<string, int>  $discounts  basis points by category id
     */
    public function __construct(private array $categories, private array $discounts) {}

    public static function none(): self
    {
        return new self([], []);
    }

    public function for(?string $categoryId): int
    {
        if ($this->discounts === []) {
            return 0;
        }
        // Three levels at most; the counter guards against a loop in broken data.
        for ($current = $categoryId, $steps = 0; $current !== null && $steps < 6; $steps++) {
            if (isset($this->discounts[$current])) {
                return $this->discounts[$current];
            }
            $current = $this->categories[$current]['parent_id'] ?? null;
        }

        return 0;
    }
}
