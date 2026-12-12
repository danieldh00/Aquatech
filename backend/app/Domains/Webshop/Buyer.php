<?php

namespace App\Domains\Webshop;

/**
 * Who the prices are for: a private customer (also a guest) or a business customer, optionally with wholesale terms.
 * A private customer never gets a business price, category discount or wholesale term (ADR 0045).
 */
final readonly class Buyer
{
    public const string PRIVATE = 'particulier';

    public const string BUSINESS = 'zakelijk';

    private function __construct(public string $group, public bool $wholesale, public int $wholesaleDiscountBp) {}

    public static function guest(): self
    {
        return new self(self::PRIVATE, false, 0);
    }

    /**
     * @param  array{group: string, wholesale: bool, wholesale_discount_bp: int}  $profile
     */
    public static function fromProfile(array $profile): self
    {
        $business = $profile['group'] === self::BUSINESS;

        return new self(
            $business ? self::BUSINESS : self::PRIVATE,
            $business && $profile['wholesale'],
            $business && $profile['wholesale'] ? max(0, $profile['wholesale_discount_bp']) : 0,
        );
    }

    public function isBusiness(): bool
    {
        return $this->group === self::BUSINESS;
    }

    /** Whether a packaging with this audience (iedereen, zakelijk, groothandel) may be sold to this buyer. */
    public function sees(string $audience): bool
    {
        return match ($audience) {
            'iedereen' => true,
            'zakelijk' => $this->isBusiness(),
            default => $this->wholesale,
        };
    }
}
