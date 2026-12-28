<?php

namespace App\Domains\Webshop\Checkout;

use App\Domains\Webshop\ShippingSettings;
use App\Support\Money;

/**
 * The shipping options of a checkout cart (Melding: TAK-0181): per delivery method of Beheer > Webshop > Verzenden the
 * price for the delivery country (weight classes, a quantity scale before them for pallet and own transport, free from
 * an amount), what blocks it (delivery rules of the articles, no rate for the country, too heavy), pickup, the
 * indicative lead time, and the shipping classes of the cart over it for the Netherlands (TAK-0080). A port of the
 * old storefront (hub/backend/src/webshop/shipping.js optionsFor/carrierOption/countriesOf/defaultMethod,
 * delivery-times.js leadFor/leadText/slowestOf, web-orders.js shippingQuote and api-web-orders.js withShippingClass).
 *
 * Amounts are euros incl. VAT as floats, rounded with the same arithmetic as the old shop (JavaScript Math.round), so
 * the total the visitor sees and confirms is the same cent for cent; CheckoutTotals turns them into cents.
 *
 * @phpstan-import-type Shipping from ShippingSettings
 * @phpstan-import-type CheckoutCart from CheckoutCarts
 *
 * @phpstan-type Lead array{min: int, max: int, day_type: string}
 * @phpstan-type Option array{method: string, label: string, price: float, free: bool, free_from: float, available: bool, reason: string, note: string, lead: Lead|null, lead_text: string, shipping_class: string|null}
 * @phpstan-type Country array{code: string, name: string}
 * @phpstan-type Quote array{weight_grams: int, countries: list<Country>, options: list<Option>}
 */
final class ShippingQuote
{
    /** The VAT rate of the shipping cost. */
    public const int VAT_RATE = 21;

    /** The delivery methods and pickup, as the checkout form may send them. */
    public const array METHODS = [...ShippingSettings::CARRIERS, 'ophalen'];

    /** The text for an unknown lead time. */
    private const string UNKNOWN_LEAD = 'Levertijd op aanvraag';

    /** Postcode patterns of the standard countries; another country takes 3 to 10 characters. */
    private const array POSTCODES = ['NL' => '/^[0-9]{4}\s?[A-Z]{2}$/', 'BE' => '/^[0-9]{4}$/', 'DE' => '/^[0-9]{5}$/', 'LU' => '/^[0-9]{4}$/', 'FR' => '/^[0-9]{5}$/'];

    /**
     * The options for this cart and delivery country.
     *
     * @param  CheckoutCart  $cart  The priced cart.
     * @param  Shipping  $config  The shipping settings.
     * @param  string  $country  The delivery country (two letters).
     * @return Quote
     */
    public static function quote(array $cart, array $config, string $country): array
    {
        $weight = 0;
        $quantity = 0;
        foreach ($cart['lines'] as $line) {
            // An article without a weight weighs the standard weight of Beheer > Webshop > Verzenden.
            $weight += $line['qty'] * ($line['weight_grams'] ?? $config['default_weight_grams']);
            $quantity += $line['qty'] * $line['stock_per'];
        }
        $options = [];
        foreach (ShippingSettings::CARRIERS as $carrier) {
            if ($config['carriers'][$carrier]['enabled']) {
                $options[] = self::carrierOption($carrier, $config, $country, $weight, $cart['total'], $quantity, $cart['blocked']);
            }
        }
        if ($config['pickup']['enabled']) {
            $options[] = ['method' => 'ophalen', 'label' => $config['pickup']['label'], 'price' => 0.0, 'free' => true, 'free_from' => 0.0, 'available' => true, 'reason' => '', 'note' => $config['pickup']['note'], 'lead' => self::leadOf($config['pickup']), 'lead_text' => '', 'shipping_class' => null];
        }
        foreach ($options as $index => $option) {
            $part = $option['method'] === 'ophalen' ? $config['pickup'] : $config['carriers'][$option['method']];
            $lead = self::cartLead($cart, $option['lead'], $part['day_type']);
            $options[$index]['lead'] = $lead;
            $options[$index]['lead_text'] = self::leadText($lead);
        }

        return ['weight_grams' => $weight, 'countries' => self::countries($config), 'options' => self::withShippingClass($options, $cart, $country)];
    }

    /**
     * The countries with a rate of a switched-on delivery method, in the order of the settings.
     *
     * @param  Shipping  $config
     * @return list<Country>
     */
    public static function countries(array $config): array
    {
        $countries = [];
        foreach (ShippingSettings::CARRIERS as $carrier) {
            if (! $config['carriers'][$carrier]['enabled']) {
                continue;
            }
            foreach ($config['carriers'][$carrier]['zones'] as $zone) {
                if (($zone['tiers'] !== [] || $zone['qty_tiers'] !== []) && ! isset($countries[$zone['country']])) {
                    $countries[$zone['country']] = ['code' => $zone['country'], 'name' => $zone['name']];
                }
            }
        }

        return array_values($countries);
    }

    /**
     * The method that is chosen: the asked one when it is available, else the first available delivery, else pickup.
     *
     * @param  list<Option>  $options
     */
    public static function defaultMethod(array $options, string $asked = ''): string
    {
        $available = array_values(array_filter($options, static fn (array $option): bool => $option['available']));
        foreach ($available as $option) {
            if ($option['method'] === $asked) {
                return $asked;
            }
        }
        foreach ($available as $option) {
            if ($option['method'] !== 'ophalen') {
                return $option['method'];
            }
        }

        return $available === [] ? '' : $available[0]['method'];
    }

    /** Whether a postcode fits the country (Dutch 1234 AB, Belgian 1234, ...; elsewhere 3 to 10 characters). */
    public static function validPostcode(string $country, string $postcode): bool
    {
        $pattern = self::POSTCODES[$country] ?? null;
        if ($pattern === null) {
            $length = mb_strlen($postcode);

            return $length >= 3 && $length <= 10;
        }

        return preg_match($pattern, $postcode) === 1;
    }

    /**
     * Rounds euros to cents as the old shop did (JavaScript Math.round(value * 100) / 100: half up, no pre-rounding).
     */
    public static function round2(float $euros): float
    {
        return floor($euros * 100 + 0.5) / 100;
    }

    /**
     * The amount incl. VAT a customer really pays for a shipping price incl. VAT. An order keeps the price excl. VAT in
     * whole cents, and one in six prices has no such amount: € 10,00 is € 8,26 excl. VAT, so € 9,99 is charged. The shop
     * shows what is charged (Melding: TAK-0546).
     */
    public static function charged(int $inclCents): int
    {
        return Money::incl($inclCents - Money::vatInside($inclCents, self::VAT_RATE), self::VAT_RATE);
    }

    /**
     * A price as the shop writes it: € 1.234,56.
     */
    public static function formatPrice(float $euros): string
    {
        return '€ '.number_format($euros, 2, ',', '.');
    }

    /**
     * The option of one delivery method.
     *
     * @param  Shipping  $config
     * @param  array<string, string>  $blocked  Why a method cannot, per method (delivery rules of the articles).
     * @return Option
     */
    private static function carrierOption(string $carrier, array $config, string $country, int $weight, float $subtotal, int $quantity, array $blocked): array
    {
        $part = $config['carriers'][$carrier];
        $zone = null;
        foreach ($part['zones'] as $entry) {
            if ($entry['country'] === $country && ($entry['tiers'] !== [] || $entry['qty_tiers'] !== [])) {
                $zone = $entry;
                break;
            }
        }
        $option = ['method' => $carrier, 'label' => $part['label'], 'price' => 0.0, 'free' => false, 'free_from' => 0.0, 'available' => false, 'reason' => '', 'note' => '', 'lead' => self::leadOf($part), 'lead_text' => '', 'shipping_class' => null];
        if (isset($blocked[$carrier])) {
            $option['reason'] = $blocked[$carrier];

            return $option;
        }
        if ($zone === null) {
            $option['reason'] = 'Bezorging naar dit land is niet mogelijk.';

            return $option;
        }
        // A quantity scale (pallet, own transport) goes before the weight classes.
        $byQuantity = $zone['qty_tiers'] !== [];
        $price = null;
        if ($byQuantity) {
            foreach ($zone['qty_tiers'] as $tier) {
                if ($quantity <= $tier['up_to_qty']) {
                    $price = $tier['price_cents'];
                    break;
                }
            }
        } else {
            foreach ($zone['tiers'] as $tier) {
                if ($weight <= $tier['up_to_grams']) {
                    $price = $tier['price_cents'];
                    break;
                }
            }
        }
        if ($price === null) {
            $option['reason'] = $byQuantity ? "Dit aantal valt buiten de tarieven van deze methode ({$part['label']})." : "Deze bestelling is te zwaar voor deze methode ({$part['label']}).";

            return $option;
        }
        $freeFrom = $zone['free_from_cents'] / 100;
        $option['available'] = true;
        $option['free_from'] = $freeFrom > 0 ? $freeFrom : 0.0;
        $option['free'] = $freeFrom > 0 && $subtotal >= $freeFrom;
        $option['price'] = $option['free'] ? 0.0 : self::charged($price) / 100;
        if ($freeFrom > 0 && ! $option['free']) {
            // As Intl.NumberFormat('nl-NL', currency EUR) writes it: a non-breaking space after the euro sign.
            $option['note'] = 'Gratis bezorging vanaf €'."\u{a0}".number_format($freeFrom, 2, ',', '.').'.';
        }

        return $option;
    }

    /**
     * The lead time of a method (null = unknown), with its kind of days.
     *
     * @param  array{lead_days: array{min: int, max: int}|null, day_type: string}  $part
     * @return Lead|null
     */
    private static function leadOf(array $part): ?array
    {
        return $part['lead_days'] === null ? null : ['min' => $part['lead_days']['min'], 'max' => $part['lead_days']['max'], 'day_type' => $part['day_type']];
    }

    /**
     * The lead time of the whole cart with this method: the slowest line. Everything in the cart is in stock (the shop
     * sells nothing else), so a line takes the method's time, unless its article has an own lead time.
     *
     * @param  CheckoutCart  $cart
     * @param  Lead|null  $method  The lead time of the method (null = unknown).
     * @param  string  $dayType  The kind of days of the method (also for an article's own lead time).
     * @return Lead|null
     */
    private static function cartLead(array $cart, ?array $method, string $dayType): ?array
    {
        if ($cart['lines'] === []) {
            return null;
        }
        $slowest = null;
        foreach ($cart['lines'] as $line) {
            $override = $line['lead_override'];
            if ($override === null && $method === null) {
                return null;
            }
            $lead = $override !== null ? ['min' => $override['min'], 'max' => $override['max'], 'day_type' => $dayType] : $method;
            if ($slowest === null || self::calendarMax($lead) > self::calendarMax($slowest)) {
                $slowest = $lead;
            }
        }

        return $slowest;
    }

    /**
     * The longest time in calendar days (working days are longer than calendar days with the same number).
     *
     * @param  Lead  $lead
     */
    private static function calendarMax(array $lead): int
    {
        return $lead['day_type'] === 'working' ? (int) ceil($lead['max'] * 7 / 5) : $lead['max'];
    }

    /**
     * The lead time as text: "Direct", "1-2 dagen", "3 werkdagen", or "Levertijd op aanvraag".
     *
     * @param  Lead|null  $lead
     */
    public static function leadText(?array $lead): string
    {
        if ($lead === null) {
            return self::UNKNOWN_LEAD;
        }
        if ($lead['max'] === 0) {
            return 'Direct';
        }
        $unit = $lead['day_type'] === 'working' ? ($lead['max'] === 1 ? 'werkdag' : 'werkdagen') : ($lead['max'] === 1 ? 'dag' : 'dagen');

        return $lead['min'] === $lead['max'] ? "{$lead['max']} {$unit}" : "{$lead['min']}-{$lead['max']} {$unit}";
    }

    /**
     * The shipping classes of the cart (TAK-0080) over the delivery options in the Netherlands: every available delivery
     * costs what the class says (charged once, with its threshold and the island surcharge), or cannot when the classes
     * rule delivery out. Pickup stays as it is; without a class the options stay the same.
     *
     * @param  list<Option>  $options
     * @param  CheckoutCart  $cart
     * @return list<Option>
     */
    private static function withShippingClass(array $options, array $cart, string $country): array
    {
        $class = $cart['shipping_class'];
        if ($class === null || $country !== 'NL') {
            return $options;
        }
        $goodsExcl = 0.0;
        foreach ($cart['by_rate'] as $row) {
            $goodsExcl += $row['excl'];
        }
        // From an amount excl. VAT to the basis of the cart total (incl. VAT, also for a business customer).
        $ratio = $goodsExcl > 0 && $cart['total'] > 0 ? $cart['total'] / $goodsExcl : 1 + self::VAT_RATE / 100;
        $price = self::round2($class['total_excl'] * (1 + self::VAT_RATE / 100));
        $freeFrom = $class['free'] && $class['free_from'] !== null ? self::round2($class['free_from'] * $ratio)
            : ($class['remaining'] !== null ? self::round2($cart['total'] + $class['remaining'] * $ratio) : 0.0);
        foreach ($options as $index => $option) {
            if ($option['method'] === 'ophalen' || ! $option['available']) {
                continue;
            }
            if (! $class['delivery_possible']) {
                $options[$index] = [...$option, 'available' => false, 'reason' => self::classBlockedReason($class)];

                continue;
            }
            $options[$index] = [...$option, 'price' => $price, 'free' => $price === 0.0, 'free_from' => $freeFrom, 'shipping_class' => $class['name']];
        }

        return $options;
    }

    /**
     * The message for a delivery the shipping classes rule out: pickup only, or not to the Wadden Islands.
     *
     * @param  array{blocked_reason: string, blocked_articles: list<string>}  $class
     */
    private static function classBlockedReason(array $class): string
    {
        $names = implode(', ', array_slice($class['blocked_articles'], 0, 3));
        if ($class['blocked_reason'] === 'eiland') {
            return $names !== '' ? "Bezorgen naar de Waddeneilanden kan niet voor {$names}. Kies Afhalen." : 'Bezorgen naar de Waddeneilanden kan niet voor deze winkelwagen. Kies Afhalen.';
        }

        return $names !== '' ? "{$names} kun je alleen afhalen." : 'Deze winkelwagen kun je alleen afhalen.';
    }
}
