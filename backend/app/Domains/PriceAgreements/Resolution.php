<?php

namespace App\Domains\PriceAgreements;

use App\Support\Money;

/**
 * The winning Prijsafspraken rule for one article and one customer (ADR 0150), and how it settles against the
 * private promo price and the wholesale tier.
 */
final readonly class Resolution
{
    /** Custom agreement of the customer on the article. */
    public const string CUSTOMER_ARTICLE = 'maatwerk_artikel';

    /** Custom agreement of the customer on (a parent of) the category. */
    public const string CUSTOMER_CATEGORY = 'maatwerk_categorie';

    /** The own business price of the article: an article exception for every business customer. */
    public const string BUSINESS_PRICE = 'zakelijke_prijs';

    /** The price group of the customer on (a parent of) the category. */
    public const string GROUP = 'prijsgroep';

    /** No rule: the normal price. */
    public const string NORMAL = 'normaal';

    /** After settling: the private promo price was lower. */
    public const string PROMO = 'actie';

    /** After settling: the wholesale tier was lower. */
    public const string TIER = 'staffel';

    /**
     * @param  string|null  $categoryId  the category the rule was set on (for a category rule)
     * @param  string|null  $agreementId  the custom agreement (for a customer rule)
     */
    public function __construct(
        public string $source,
        public ?Adjustment $adjustment = null,
        public ?string $categoryId = null,
        public ?string $agreementId = null,
    ) {}

    public static function normal(): self
    {
        return new self(self::NORMAL);
    }

    /**
     * The price the customer pays. Rules never add up: only the winning rule applies. Above the gross price (a
     * surcharge, or a net price above gross) the customer pays exactly that: no promo, no tier. Otherwise the lowest
     * of the rule's price, the private promo price and the tier price wins.
     *
     * @param  int  $grossCents  gross price excluding VAT of what is sold
     * @param  int|null  $promoCents  the lowered private promo price of what is sold, or null without an active lowering
     * @param  int  $tierBp  the wholesale tier discount for this quantity (0 = none)
     * @param  int  $factor  base units in what is sold
     * @return array{price_cents: int, source: string, surcharge: bool}
     */
    public function settle(int $grossCents, ?int $promoCents = null, int $tierBp = 0, int $factor = 1): array
    {
        $price = $this->adjustment?->on($grossCents, $factor) ?? $grossCents;
        if ($price > $grossCents) {
            return ['price_cents' => $price, 'source' => $this->source, 'surcharge' => true];
        }
        $source = $this->source;
        if ($tierBp > 0) {
            $tierPrice = Money::percentOff($grossCents, $tierBp);
            if ($tierPrice < $price) {
                [$price, $source] = [$tierPrice, self::TIER];
            }
        }
        if ($promoCents !== null && $promoCents < $price) {
            [$price, $source] = [$promoCents, self::PROMO];
        }

        return ['price_cents' => $price, 'source' => $source, 'surcharge' => false];
    }
}
