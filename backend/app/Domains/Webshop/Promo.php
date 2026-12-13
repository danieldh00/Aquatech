<?php

namespace App\Domains\Webshop;

use App\Support\Money;

/**
 * A temporary price change on the private-customer price (old TAK-0013): lower or higher, in basis points or in cents
 * excluding VAT, with an optional first and last day (Europe/Amsterdam, both inclusive). The regular sale price of the
 * article never changes; outside the period it applies again by itself.
 */
final readonly class Promo
{
    public const string KIND_PCT = 'pct';

    public const string KIND_AMOUNT = 'amount';

    public const array KINDS = [self::KIND_PCT, self::KIND_AMOUNT];

    /** Highest lowering in basis points (99,99%) and highest raise (500%). */
    public const int MAX_LOWER_BP = 9999;

    public const int MAX_RAISE_BP = 50000;

    /** Highest fixed amount: 1000,00 euro. */
    public const int MAX_AMOUNT_CENTS = 100000;

    public function __construct(public string $kind, public int $value, public ?string $from, public ?string $until) {}

    /** Today in Europe/Amsterdam as Y-m-d: promo days are calendar days there. */
    public static function today(): string
    {
        return now('Europe/Amsterdam')->toDateString();
    }

    /** gepland, actief or verlopen on the given day. */
    public function status(string $today): string
    {
        if ($this->from !== null && $today < $this->from) {
            return 'gepland';
        }
        if ($this->until !== null && $today > $this->until) {
            return 'verlopen';
        }

        return 'actief';
    }

    /**
     * The price after the change on that day.
     *
     * @return array{price: int, active: bool, lowered: bool, percent: int}
     */
    public static function apply(int $regularCents, ?self $promo, string $today): array
    {
        if ($promo === null || $regularCents <= 0 || $promo->status($today) !== 'actief') {
            return ['price' => $regularCents, 'active' => false, 'lowered' => false, 'percent' => 0];
        }
        $changed = $promo->kind === self::KIND_PCT
            ? Money::mulDiv($regularCents, Money::WHOLE_BP + $promo->value, Money::WHOLE_BP)
            : $regularCents + $promo->value;
        $price = max(1, $changed);
        $lowered = $price < $regularCents;

        return [
            'price' => $price,
            'active' => true,
            'lowered' => $lowered,
            'percent' => $lowered ? Money::mulDiv($regularCents - $price, 100, $regularCents) : 0,
        ];
    }
}
