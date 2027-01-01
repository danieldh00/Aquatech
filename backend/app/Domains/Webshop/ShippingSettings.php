<?php

namespace App\Domains\Webshop;

use App\Domains\Settings\Settings;

/**
 * The shipping methods of the shop (setting `shopShipping`, ADR 0123): DPD, pallet and own transport with rates per
 * country (weight classes, for pallet and own transport also a quantity scale) and free delivery from an amount, pickup,
 * the weight of an article without a weight and the indicative lead time per method. The same rules as the old
 * shipping.js; amounts here in cents incl. VAT. The shop reads it from the catalogue and computes the costs itself
 * (ADR 0046). Delivery leads: pallet and own transport are only on when switched on; pickup is never preselected.
 *
 * @phpstan-type Lead array{min: int, max: int}
 * @phpstan-type Zone array{country: string, name: string, free_from_cents: int, tiers: list<array{up_to_grams: int, price_cents: int}>, qty_tiers: list<array{up_to_qty: int, price_cents: int}>}
 * @phpstan-type Carrier array{enabled: bool, label: string, lead_days: Lead|null, day_type: string, zones: list<Zone>}
 * @phpstan-type Pickup array{enabled: bool, label: string, note: string, lead_days: Lead|null, day_type: string}
 * @phpstan-type Shipping array{pickup: Pickup, default_weight_grams: int, lead_help: string, carriers: array<string, Carrier>}
 */
final class ShippingSettings
{
    public const string KEY = 'shopShipping';

    /** The delivery methods, in the order of the choice list (pickup always comes last). */
    public const array CARRIERS = ['dpd', 'pallet', 'eigen'];

    /** Every lead time counts working days (Melding: TAK-0633). Older settings and pages may still say calendar days: the same number, now read as working days. */
    public const string DAY_TYPE = 'working';

    /** The explanation behind the "?" at every lead time in the shop, until someone writes another one. */
    public const string LEAD_HELP = 'Dit is de verwachte levertijd in werkdagen onder normale omstandigheden.';

    public const int MAX_LEAD_HELP = 300;

    public const int MAX_ZONES = 30;

    public const int MAX_TIERS = 20;

    /** Highest price of a weight class (1000 euro) and of a quantity class (10,000 euro), in cents. */
    public const int MAX_TIER_CENTS = 100000;

    public const int MAX_QTY_TIER_CENTS = 1000000;

    public const int MAX_LEAD_DAYS = 365;

    /** Country names of the standard countries. */
    public const array COUNTRY_NAMES = ['NL' => 'Nederland', 'BE' => 'België', 'DE' => 'Duitsland', 'LU' => 'Luxemburg', 'FR' => 'Frankrijk'];

    private const array LABELS = ['dpd' => 'Bezorging door DPD', 'pallet' => 'Bezorging per pallet', 'eigen' => 'Eigen transport'];

    private const array LEADS = ['dpd' => [1, 2], 'pallet' => [3, 5], 'eigen' => [5, 10]];

    public function __construct(private readonly Settings $settings) {}

    /**
     * The stored shipping settings, or the standard values.
     *
     * @return Shipping
     */
    public function config(): array
    {
        return $this->settings->isStored(self::KEY) ? self::clean($this->settings->array(self::KEY)) : self::defaults();
    }

    /**
     * Whether the shop offers this method (dpd, pallet, eigen or ophalen). Until the settings are stored here the shop
     * still decides itself (old value), so then every known method counts as offered.
     */
    public function offers(string $method): bool
    {
        if (! $this->settings->isStored(self::KEY)) {
            return true;
        }
        $config = $this->config();

        return $method === 'ophalen' ? $config['pickup']['enabled'] : ($config['carriers'][$method]['enabled'] ?? false);
    }

    /**
     * Stores the shipping settings (cleaned).
     *
     * @param  array<mixed>  $config
     * @return Shipping
     */
    public function save(array $config): array
    {
        $clean = self::clean($config);
        $this->settings->set(self::KEY, $clean);

        return $clean;
    }

    /**
     * The standard values (as in the old app): DPD within the Netherlands, pallet and own transport off,
     * pickup off: delivery is leading, pickup is possible only once switched on in Beheer > Webshop > Verzenden.
     *
     * @return Shipping
     */
    public static function defaults(): array
    {
        $carriers = [];
        foreach (self::CARRIERS as $carrier) {
            [$min, $max] = self::LEADS[$carrier];
            $carriers[$carrier] = ['enabled' => $carrier === 'dpd', 'label' => self::LABELS[$carrier], 'lead_days' => ['min' => $min, 'max' => $max], 'day_type' => self::DAY_TYPE, 'zones' => []];
        }
        $carriers['dpd']['zones'] = [[
            'country' => 'NL', 'name' => 'Nederland', 'free_from_cents' => 15000,
            'tiers' => [
                ['up_to_grams' => 2000, 'price_cents' => 695], ['up_to_grams' => 5000, 'price_cents' => 895],
                ['up_to_grams' => 10000, 'price_cents' => 1195], ['up_to_grams' => 23000, 'price_cents' => 1595],
            ],
            'qty_tiers' => [],
        ]];

        return [
            'pickup' => ['enabled' => false, 'label' => 'Afhalen in Nunspeet', 'note' => '', 'lead_days' => ['min' => 0, 'max' => 0], 'day_type' => self::DAY_TYPE],
            'default_weight_grams' => 1000,
            'lead_help' => self::LEAD_HELP,
            'carriers' => $carriers,
        ];
    }

    /**
     * Cleans stored or entered settings: unknown fields away, amounts and numbers within their bounds, classes sorted
     * ascending and every class and country once. A missing part keeps its standard value.
     *
     * @param  array<mixed>  $input
     * @return Shipping
     */
    public static function clean(array $input): array
    {
        $standard = self::defaults();
        $pickup = is_array($input['pickup'] ?? null) ? $input['pickup'] : [];
        $weight = $input['default_weight_grams'] ?? null;
        $config = [
            'pickup' => [
                'enabled' => ($pickup['enabled'] ?? false) === true,
                'label' => self::text($pickup['label'] ?? null, 60) ?: $standard['pickup']['label'],
                'note' => self::text($pickup['note'] ?? null, 300),
                ...self::leadOf($pickup, $standard['pickup']),
            ],
            'default_weight_grams' => is_int($weight) && $weight >= 0 && $weight <= 100000 ? $weight : $standard['default_weight_grams'],
            // Empty brings the standard text back: every lead time keeps its explanation.
            'lead_help' => self::text($input['lead_help'] ?? null, self::MAX_LEAD_HELP) ?: self::LEAD_HELP,
            'carriers' => [],
        ];
        $carriers = is_array($input['carriers'] ?? null) ? $input['carriers'] : [];
        foreach (self::CARRIERS as $carrier) {
            $entry = is_array($carriers[$carrier] ?? null) ? $carriers[$carrier] : null;
            $base = $standard['carriers'][$carrier];
            if ($entry === null) {
                $config['carriers'][$carrier] = $base;

                continue;
            }
            $config['carriers'][$carrier] = [
                'enabled' => $carrier === 'dpd' ? ($entry['enabled'] ?? true) !== false : ($entry['enabled'] ?? false) === true,
                'label' => self::text($entry['label'] ?? null, 60) ?: self::LABELS[$carrier],
                ...self::leadOf($entry, $base),
                'zones' => self::zones($entry['zones'] ?? null, $carrier !== 'dpd'),
            ];
        }

        return $config;
    }

    /**
     * The shipping settings of the old app (camelCase, amounts in euros) in this form; null when the value is no
     * object with at least one method.
     *
     * @return Shipping|null
     */
    public static function fromLegacy(mixed $old): ?array
    {
        if (! is_array($old) || ! array_any(['pickup', ...self::CARRIERS], static fn (string $key): bool => is_array($old[$key] ?? null))) {
            return null;
        }
        $leadOf = static function (array $part): array {
            if (! array_key_exists('leadDays', $part)) {
                return [];
            }
            $lead = $part['leadDays'];

            if (! is_array($lead) || ! is_numeric($lead['min'] ?? null)) {
                return ['lead_days' => null];
            }
            $min = (int) $lead['min'];

            return ['lead_days' => ['min' => $min, 'max' => is_numeric($lead['max'] ?? null) ? (int) $lead['max'] : $min]];
        };
        $cents = static fn (mixed $euros): mixed => is_numeric($euros) ? (int) round((float) $euros * 100) : null;
        $pickup = is_array($old['pickup'] ?? null) ? $old['pickup'] : [];
        $dpd = is_array($old['dpd'] ?? null) ? $old['dpd'] : [];
        $weight = $old['defaultWeightGrams'] ?? $dpd['defaultWeightGrams'] ?? null;
        $input = [
            'pickup' => ['enabled' => ($pickup['enabled'] ?? true) !== false, 'label' => $pickup['label'] ?? null, 'note' => $pickup['note'] ?? null, ...$leadOf($pickup)],
            'default_weight_grams' => is_numeric($weight) ? (int) round((float) $weight) : null,
            'carriers' => [],
        ];
        foreach (self::CARRIERS as $carrier) {
            $part = is_array($old[$carrier] ?? null) ? $old[$carrier] : [];
            $zones = [];
            foreach (is_array($part['zones'] ?? null) ? $part['zones'] : [] as $zone) {
                if (! is_array($zone)) {
                    continue;
                }
                $zones[] = [
                    'country' => $zone['country'] ?? null,
                    'name' => $zone['name'] ?? null,
                    'free_from_cents' => $cents($zone['freeFrom'] ?? null),
                    'tiers' => array_map(static fn (mixed $tier): array => is_array($tier) ? ['up_to_grams' => is_numeric($tier['upToGrams'] ?? null) ? (int) round((float) $tier['upToGrams']) : null, 'price_cents' => $cents($tier['price'] ?? null)] : [], is_array($zone['tiers'] ?? null) ? array_values($zone['tiers']) : []),
                    'qty_tiers' => array_map(static fn (mixed $tier): array => is_array($tier) ? ['up_to_qty' => is_numeric($tier['upToQty'] ?? null) ? (int) round((float) $tier['upToQty']) : null, 'price_cents' => $cents($tier['price'] ?? null)] : [], is_array($zone['qtyTiers'] ?? null) ? array_values($zone['qtyTiers']) : []),
                ];
            }
            $input['carriers'][$carrier] = [
                'enabled' => $carrier === 'dpd' ? ($part['enabled'] ?? true) !== false : ($part['enabled'] ?? false) === true,
                'label' => $part['label'] ?? null,
                ...$leadOf($part),
                'zones' => $zones,
            ];
        }

        return self::clean($input);
    }

    /**
     * The lead time of a method. A missing field keeps the standard; an explicit null means
     * "lead time unknown".
     *
     * @param  array<mixed>  $part
     * @param  array{lead_days: Lead|null, day_type: string}  $standard
     * @return array{lead_days: Lead|null, day_type: string}
     */
    private static function leadOf(array $part, array $standard): array
    {
        if (! array_key_exists('lead_days', $part)) {
            return ['lead_days' => $standard['lead_days'], 'day_type' => self::DAY_TYPE];
        }
        $lead = $part['lead_days'];
        if (! is_array($lead) || ! is_int($lead['min'] ?? null)) {
            return ['lead_days' => null, 'day_type' => self::DAY_TYPE];
        }
        $min = max(0, min(self::MAX_LEAD_DAYS, $lead['min']));
        $max = is_int($lead['max'] ?? null) ? max($min, min(self::MAX_LEAD_DAYS, $lead['max'])) : $min;

        return ['lead_days' => ['min' => $min, 'max' => $max], 'day_type' => self::DAY_TYPE];
    }

    /**
     * The rates per country of one method: every country once, at most MAX_ZONES.
     *
     * @return list<Zone>
     */
    private static function zones(mixed $raw, bool $withQuantity): array
    {
        $zones = [];
        foreach (array_slice(is_array($raw) ? array_values($raw) : [], 0, self::MAX_ZONES) as $entry) {
            $country = is_array($entry) && is_string($entry['country'] ?? null) ? strtoupper(trim($entry['country'])) : '';
            if (preg_match('/^[A-Z]{2}$/', $country) !== 1 || isset($zones[$country])) {
                continue;
            }
            $free = $entry['free_from_cents'] ?? null;
            $zones[$country] = [
                'country' => $country,
                'name' => self::text($entry['name'] ?? null, 60) ?: (self::COUNTRY_NAMES[$country] ?? $country),
                'free_from_cents' => is_int($free) && $free > 0 && $free <= 10000000 ? $free : 0,
                'tiers' => array_map(static fn (array $tier): array => ['up_to_grams' => $tier[0], 'price_cents' => $tier[1]], self::tiers($entry['tiers'] ?? null, 'up_to_grams', self::MAX_TIER_CENTS)),
                'qty_tiers' => $withQuantity ? array_map(static fn (array $tier): array => ['up_to_qty' => $tier[0], 'price_cents' => $tier[1]], self::tiers($entry['qty_tiers'] ?? null, 'up_to_qty', self::MAX_QTY_TIER_CENTS)) : [],
            ];
        }

        return array_values($zones);
    }

    /**
     * Rate classes ascending on their bound, every bound once, at most MAX_TIERS, as [bound, price in cents].
     *
     * @return list<array{int, int}>
     */
    private static function tiers(mixed $raw, string $bound, int $maxCents): array
    {
        $tiers = [];
        foreach (array_slice(is_array($raw) ? array_values($raw) : [], 0, self::MAX_TIERS) as $entry) {
            $upTo = is_array($entry) ? ($entry[$bound] ?? null) : null;
            $price = is_array($entry) ? ($entry['price_cents'] ?? null) : null;
            if (! is_int($upTo) || $upTo < 1 || $upTo > 1000000 || ! is_int($price) || $price < 0 || $price > $maxCents || isset($tiers[$upTo])) {
                continue;
            }
            $tiers[$upTo] = [$upTo, $price];
        }
        ksort($tiers);

        return array_values($tiers);
    }

    /** Trimmed text without control characters, at most this many characters. */
    private static function text(mixed $value, int $max): string
    {
        if (! is_string($value)) {
            return '';
        }

        return mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $value)), 0, $max);
    }
}
