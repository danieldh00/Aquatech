<?php

namespace App\Domains\Webshop\ShippingClasses;

use App\Domains\Webshop\Buyer;

/**
 * The shipping-class quote for a set of priced lines (Melding: TAK-0080, ADR 0152): the webshop cart, an order that
 * is placed, a quote or a manual order. Only for delivery in the Netherlands; elsewhere, or without classes, the quote
 * is inactive and the caller keeps its own shipping cost.
 *
 * @phpstan-import-type Quote from ClassShipping
 *
 * @phpstan-type ClassLine array{article_id: string, name: string, qty: int, packaging: array{code: string, factor: int}|null}
 */
final class CartShipping
{
    /** The only country the classes apply to (other countries: out of scope of TAK-0080). */
    public const string COUNTRY = 'NL';

    public function __construct(
        private readonly ShippingClasses $classes,
        private readonly ClassResolver $resolver,
        private readonly IslandPostcodes $islands,
    ) {}

    /**
     * The quote for these lines.
     *
     * @param  list<ClassLine>  $lines  qty in the unit of the line (a packaging line counts qty x factor base units)
     * @param  string  $type  particulier, zakelijk or groothandel (ClassShipping::typeOf)
     * @param  int  $subtotalExclCents  the goods after discounts, excl. VAT and shipping
     * @param  string|null  $country  the delivery country (null = not known yet: the Netherlands)
     * @param  string|null  $postcode  the delivery postcode, for the Wadden Islands
     * @return Quote
     */
    public function quote(array $lines, string $type, int $subtotalExclCents, ?string $country, ?string $postcode): array
    {
        if (($country ?? self::COUNTRY) !== self::COUNTRY || $lines === []) {
            return ClassShipping::inactive();
        }
        $classes = $this->classes->rows();
        if ($classes === []) {
            return ClassShipping::inactive();
        }
        $lineClasses = $this->resolver->forLines(array_map(static fn (array $line): array => [
            'article_id' => $line['article_id'],
            'base_qty' => $line['qty'] * ($line['packaging']['factor'] ?? 1),
            'packaging_code' => $line['packaging']['code'] ?? null,
        ], $lines), $classes);

        return ClassShipping::quote($lineClasses, array_column($lines, 'name'), $type, $subtotalExclCents, IslandPostcodes::islandOf($postcode, $this->islands->ranges()));
    }

    /** The customer type of a buyer (particulier, zakelijk or groothandel), for the threshold. */
    public static function typeOf(Buyer $buyer): string
    {
        return ClassShipping::typeOf($buyer);
    }
}
