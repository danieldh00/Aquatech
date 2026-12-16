<?php

namespace App\Domains\Webshop\ShippingClasses;

use App\Domains\Webshop\Buyer;

/**
 * The shipping cost of a cart, quote or order from its shipping classes (Melding: TAK-0080, ADR 0152). Pure
 * calculation: the heaviest class over all lines sets rate and free-shipping threshold, charged once. The threshold
 * is per customer type and compares with the subtotal after discounts, excl. VAT and shipping; an empty threshold
 * means never free. A line in a pickup-only class rules out delivery. On a Wadden Island a line whose class has
 * "niet" rules out delivery; otherwise the highest island surcharge of the classes in the cart is added once, also
 * when the shipping is free. Pickup is always free and never gets a surcharge.
 *
 * @phpstan-import-type ClassRow from ShippingClasses
 *
 * @phpstan-type Quote array{active: bool, class: array{id: string, name: string}|null, rate_cents: int, free_from_cents: int|null, free: bool, remaining_cents: int|null, shipping_excl_cents: int, island: string|null, island_surcharge_cents: int, total_excl_cents: int, delivery_possible: bool, blocked_reason: string|null, blocked_articles: list<string>}
 */
final class ClassShipping
{
    /** Customer types for the free-shipping threshold. */
    public const string PRIVATE = 'particulier';

    public const string BUSINESS = 'zakelijk';

    public const string WHOLESALE = 'groothandel';

    public const array TYPES = [self::PRIVATE, self::BUSINESS, self::WHOLESALE];

    /** Why delivery is not possible. */
    public const string BLOCKED_PICKUP_ONLY = 'alleen_afhalen';

    public const string BLOCKED_ISLAND = 'eiland';

    /** The customer type of a buyer: wholesale before business. */
    public static function typeOf(Buyer $buyer): string
    {
        return $buyer->wholesale ? self::WHOLESALE : ($buyer->isBusiness() ? self::BUSINESS : self::PRIVATE);
    }

    /**
     * The quote. Inactive (and zero) when no line has a class: the caller then keeps its old shipping cost.
     *
     * @param  list<ClassRow|null>  $lineClasses  the class of every line (ClassResolver::forLines)
     * @param  list<string>  $lineNames  the article name of every line, for the message when delivery is not possible
     * @param  string  $type  particulier, zakelijk or groothandel
     * @param  int  $subtotalExclCents  the goods after discounts, excl. VAT and shipping
     * @param  string|null  $island  the island of the delivery address, or null
     * @return Quote
     */
    public static function quote(array $lineClasses, array $lineNames, string $type, int $subtotalExclCents, ?string $island): array
    {
        $heaviest = ClassResolver::heaviest($lineClasses);
        if ($heaviest === null) {
            return self::inactive();
        }
        $pickupOnly = [];
        $noIsland = [];
        $surcharge = 0;
        foreach ($lineClasses as $index => $class) {
            if ($class === null) {
                continue;
            }
            $name = $lineNames[$index] ?? '';
            if ($class['pickup_only']) {
                $pickupOnly[$name] = true;
            }
            if ($island !== null && $class['island_rule'] === ShippingClass::ISLAND_NONE) {
                $noIsland[$name] = true;
            }
            if ($island !== null && $class['island_rule'] === ShippingClass::ISLAND_SURCHARGE) {
                $surcharge = max($surcharge, $class['island_surcharge_cents']);
            }
        }
        $freeFrom = match ($type) {
            self::WHOLESALE => $heaviest['free_wholesale_cents'],
            self::BUSINESS => $heaviest['free_business_cents'],
            default => $heaviest['free_private_cents'],
        };
        $free = $freeFrom !== null && $subtotalExclCents >= $freeFrom;
        $shipping = $free ? 0 : $heaviest['rate_cents'];
        $blockedReason = $pickupOnly !== [] ? self::BLOCKED_PICKUP_ONLY : ($noIsland !== [] ? self::BLOCKED_ISLAND : null);
        $blocked = array_map('strval', array_keys($pickupOnly !== [] ? $pickupOnly : $noIsland));

        return [
            'active' => true,
            'class' => ['id' => $heaviest['id'], 'name' => $heaviest['name']],
            'rate_cents' => $heaviest['rate_cents'],
            'free_from_cents' => $freeFrom,
            'free' => $free,
            'remaining_cents' => $freeFrom !== null && ! $free ? $freeFrom - $subtotalExclCents : null,
            'shipping_excl_cents' => $shipping,
            'island' => $island,
            'island_surcharge_cents' => $blockedReason === null ? $surcharge : 0,
            'total_excl_cents' => $blockedReason === null ? $shipping + $surcharge : 0,
            'delivery_possible' => $blockedReason === null,
            'blocked_reason' => $blockedReason,
            'blocked_articles' => $blocked,
        ];
    }

    /**
     * No class in play.
     *
     * @return Quote
     */
    public static function inactive(): array
    {
        return [
            'active' => false, 'class' => null, 'rate_cents' => 0, 'free_from_cents' => null, 'free' => false, 'remaining_cents' => null,
            'shipping_excl_cents' => 0, 'island' => null, 'island_surcharge_cents' => 0, 'total_excl_cents' => 0,
            'delivery_possible' => true, 'blocked_reason' => null, 'blocked_articles' => [],
        ];
    }
}
