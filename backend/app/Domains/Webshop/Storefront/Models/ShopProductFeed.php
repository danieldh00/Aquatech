<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\KeywordLists;

/**
 * What the product page reads from the catalogue feed besides the catalogue itself (Melding: TAK-0183): the shown
 * description, specifications, EAN and PDFs per code, the delivery terms per article, the related articles, the
 * delivery methods and online payment. A port of detailsOf, leadInfoOf, relatedFromFeed, shippingSettingOf and
 * onlinePayment in hub/backend/src/webshop/api-storefront-data.js, with the parts of sanitizeShipping
 * (hub/backend/src/webshop/shipping.js) the product page uses.
 *
 * @phpstan-type Spec array{name: string, value: string, key?: string}
 * @phpstan-type SpecHelp array{keys: array<string, string>, names: array<string, string>}
 * @phpstan-type Document array{id: string, name: string, size: int|float}
 * @phpstan-type Details array{description: string, specifications: list<Spec>, ean: string, documents: list<Document>, brand?: string, seoTitle?: string, seoDescription?: string, pumpCurve?: list<array{float, float}>}
 * @phpstan-type Rule array{method: string, minQty: int|float, maxQty: int|float|null}
 * @phpstan-type LeadInfo array{override: array{min: int|float, max: int|float}|null, supplierLeadDays: int|float|null, expectedDate: string, itemRules: list<Rule>}
 * @phpstan-type Lead array{min: int, max: int}
 * @phpstan-type Method array{enabled: bool, label: string, lead: Lead|null, zones: list<array{freeFrom: float, rates: bool}>}
 * @phpstan-type Shipping array{carriers: array<string, Method>, pickup: Method}
 * @phpstan-type Related array{fits: list<string>, together: list<string>}
 * @phpstan-type ProductFeed array{details: array<string, Details>, lead: array<string, LeadInfo>, related: array<string, Related>, shipping: Shipping, online: bool, specHelp?: SpecHelp}
 */
final class ShopProductFeed
{
    /** The delivery methods in their order (CARRIERS). */
    public const array CARRIERS = ['dpd', 'pallet', 'eigen'];

    /** The labels of the delivery methods without an own label (CARRIER_LABELS). */
    private const array LABELS = ['dpd' => 'Bezorging door DPD', 'pallet' => 'Bezorging per pallet', 'eigen' => 'Eigen transport'];

    /** The standard lead times in working days (DEFAULT_LEADS). */
    private const array LEADS = ['pickup' => [0, 0], 'dpd' => [1, 2], 'pallet' => [3, 5], 'eigen' => [5, 10]];

    /** The longest description (MAX_DESCRIPTION). */
    private const int MAX_DESCRIPTION = 5000;

    /** The most specifications (MAX_SPECIFICATIONS). */
    private const int MAX_SPECIFICATIONS = 30;

    /**
     * The product parts of a feed (plain arrays, as the storefront read the JSON).
     *
     * @param  array<string, mixed>  $feed  The catalogue feed.
     * @return ProductFeed
     */
    public static function of(array $feed): array
    {
        $articles = ShopKnowledge::listOf($feed['articles'] ?? null);
        $groups = ShopKnowledge::listOf($feed['groups'] ?? null);
        $groupDetails = [];
        foreach ($groups as $group) {
            $groupDetails[JsValue::string($group['id'] ?? null)] = [...self::shown($group, null), 'documents' => self::documents($group)];
        }
        $details = [];
        $lead = [];
        foreach ($articles as $article) {
            $groupShown = JsValue::truthy($article['group_id'] ?? null) ? ($groupDetails[JsValue::string($article['group_id'])] ?? null) : null;
            $code = JsValue::string($article['code'] ?? null);
            $details[$code] = [...self::shown($article, $groupShown), 'documents' => [...self::documents($article), ...($groupShown['documents'] ?? [])], ...self::pumpCurve($article['pump_curve'] ?? null)];
            $lead[$code] = self::leadInfo($article['delivery'] ?? null);
        }
        $byId = [];
        foreach ($groups as $group) {
            $byId[JsValue::string($group['id'] ?? null)] = $group;
        }
        foreach ($byId as $id => $group) {
            $details[JsValue::string($group['code'] ?? null)] = $groupDetails[$id];
        }
        $payments = $feed['payments'] ?? null;

        return [
            'details' => $details,
            'lead' => $lead,
            'related' => self::related([...$articles, ...$groups]),
            'shipping' => self::shipping($feed['shipping'] ?? null),
            'online' => is_array($payments) && JsValue::truthy($payments['online'] ?? null),
        ];
    }

    /**
     * The shown details of an article or article group, falling back to its group (shownDetails without the webshop
     * product columns, which the feed does not carry).
     *
     * @param  array<string, mixed>  $owner
     *                                       The brand and the description for search engines also fall back to the group; the title for search engines does not,
     *                                       because then every sub-article would have the same page title (Melding: TAK-0462). A description that is still a list of
     *                                       keywords from the old shop counts as empty.
     * @param  array{description: string, specifications: list<Spec>, brand: string, seoDescription: string}|null  $group
     * @return array{description: string, specifications: list<Spec>, ean: string, brand: string, seoTitle: string, seoDescription: string}
     */
    private static function shown(array $owner, ?array $group): array
    {
        $own = self::description(JsValue::text($owner['description'] ?? null));
        $specs = self::specifications($owner['specifications'] ?? null);
        $brand = JsValue::trim(JsValue::text($owner['brand'] ?? null));
        $seoDescription = JsValue::trim(JsValue::text($owner['seo_description'] ?? null));
        $seoDescription = KeywordLists::isKeywordList($seoDescription) ? '' : $seoDescription;

        return [
            'description' => $own !== '' ? $own : ($group['description'] ?? ''),
            'specifications' => $specs !== [] ? $specs : ($group['specifications'] ?? []),
            'ean' => JsValue::text($owner['ean'] ?? null),
            'brand' => $brand !== '' ? $brand : ($group['brand'] ?? ''),
            'seoTitle' => JsValue::trim(JsValue::text($owner['seo_title'] ?? null)),
            'seoDescription' => $seoDescription !== '' ? $seoDescription : ($group['seoDescription'] ?? ''),
        ];
    }

    /**
     * The measuring points of a pump (Melding: TAK-0637) as pairs of m³ per hour and metres; nothing without at least two.
     *
     * @return array{pumpCurve?: list<array{float, float}>}
     */
    private static function pumpCurve(mixed $raw): array
    {
        $points = array_map(static fn (array $point): array => [self::number($point['flow'] ?? null), self::number($point['head'] ?? null)], ShopKnowledge::listOf($raw));

        return count($points) > 1 ? ['pumpCurve' => $points] : [];
    }

    /** A description as the shop keeps it (sanitizeDescription). */
    private static function description(string $raw): string
    {
        $text = (string) preg_replace('/\r\n?/', "\n", $raw);
        $text = (string) preg_replace('/[\x{0000}-\x{0009}\x{000b}-\x{001f}\x{007f}]/u', ' ', $text);
        $lines = array_map(static fn (string $line): string => JsValue::trim((string) preg_replace('/ {2,}/', ' ', $line)), explode("\n", $text));
        $text = JsValue::trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $lines)));

        return JsValue::slice($text, self::MAX_DESCRIPTION);
    }

    /**
     * The specifications as the shop keeps them (specificationsOf: the feed value through JSON, then sanitizeSpecifications).
     *
     * @return list<Spec>
     */
    private static function specifications(mixed $raw): array
    {
        $raw = $raw === null || $raw === false || $raw === '' || $raw === 0 ? [] : $raw;
        $entries = [];
        if (is_array($raw) && array_is_list($raw)) {
            foreach ($raw as $entry) {
                $entries[] = is_array($entry) && ! array_is_list($entry) ? ['name' => $entry['name'] ?? null, 'value' => $entry['value'] ?? null, 'key' => $entry['key'] ?? null] : ['name' => null, 'value' => null];
            }
        } elseif (is_string($raw)) {
            foreach (preg_split('/\r?\n/', $raw) ?: [] as $line) {
                $colon = mb_strpos($line, ':');
                $entries[] = $colon !== false && $colon > 0 ? ['name' => mb_substr($line, 0, $colon), 'value' => mb_substr($line, $colon + 1)] : ['name' => '', 'value' => ''];
            }
        }
        $clean = static fn (mixed $value, int $max): string => JsValue::slice(JsValue::trim((string) preg_replace('/ {2,}/', ' ', (string) preg_replace('/[\x{0000}-\x{001f}\x{007f}]/u', ' ', $value === null ? '' : JsValue::string($value)))), $max);
        $specs = [];
        foreach ($entries as $entry) {
            $spec = ['name' => $clean($entry['name'], 60), 'value' => $clean($entry['value'], 200)];
            if ($spec['name'] !== '' && $spec['value'] !== '') {
                $key = $entry['key'] ?? null;
                $specs[] = is_string($key) && $key !== '' ? [...$spec, 'key' => $key] : $spec;
            }
        }

        return array_slice($specs, 0, self::MAX_SPECIFICATIONS);
    }

    /**
     * The explanations for customers from the feed specs (Melding: TAK-0632): by attribute key, and by name for the free
     * specifications, which have no key. A name that two attributes share is left out there: the text could be the wrong one.
     *
     * @param  array<mixed>  $specs
     * @return SpecHelp
     */
    public static function specHelp(array $specs): array
    {
        $attributes = ShopKnowledge::listOf($specs['attributes'] ?? null);
        $name = static fn (array $attribute): string => mb_strtolower(JsValue::trim(JsValue::string($attribute['name'] ?? null)));
        $used = array_count_values(array_map($name, $attributes));
        $help = ['keys' => [], 'names' => []];
        foreach ($attributes as $attribute) {
            $text = self::description(JsValue::text($attribute['help'] ?? null));
            if ($text === '') {
                continue;
            }
            $help['keys'][JsValue::string($attribute['key'] ?? null)] = $text;
            if ($used[$name($attribute)] === 1) {
                $help['names'][$name($attribute)] = $text;
            }
        }

        return $help;
    }

    /**
     * The rows of the table "Specificaties" with their explanation, for the page.
     *
     * @param  list<Spec>  $specs
     * @param  SpecHelp|null  $help
     * @return list<array{name: string, value: string, help?: string}>
     */
    public static function explained(array $specs, ?array $help): array
    {
        return array_map(static function (array $spec) use ($help): array {
            $text = $help['keys'][$spec['key'] ?? ''] ?? $help['names'][mb_strtolower($spec['name'])] ?? '';

            return ['name' => $spec['name'], 'value' => $spec['value'], ...($text === '' ? [] : ['help' => $text])];
        }, $specs);
    }

    /**
     * The PDFs of an article or article group, with the owner id in the id (documentsOf).
     *
     * @param  array<string, mixed>  $owner
     * @return list<Document>
     */
    private static function documents(array $owner): array
    {
        $documents = [];
        foreach (ShopKnowledge::listOf($owner['documents'] ?? null) as $document) {
            $size = self::number($document['size_bytes'] ?? null);
            $documents[] = [
                'id' => JsValue::string($owner['id'] ?? null).'.'.JsValue::string($document['id'] ?? null),
                'name' => JsValue::string($document['name'] ?? null),
                'size' => is_nan($size) || $size == 0 ? 0 : self::whole($size),
            ];
        }

        return $documents;
    }

    /**
     * The delivery terms of an article (deliveryInfoOf with rulesFromApi).
     *
     * @return LeadInfo
     */
    private static function leadInfo(mixed $delivery): array
    {
        $terms = is_array($delivery) ? $delivery : [];
        $lead = $terms['lead_days'] ?? null;
        $rules = [];
        foreach (is_array($terms['rules'] ?? null) && array_is_list($terms['rules']) ? $terms['rules'] : [] as $rule) {
            $rule = is_array($rule) ? $rule : [];
            $min = self::number($rule['min_qty'] ?? null);
            $rules[] = [
                'method' => JsValue::string($rule['method'] ?? null),
                'minQty' => is_nan($min) || $min == 0 ? 1 : self::whole($min),
                'maxQty' => ($rule['max_qty'] ?? null) === null ? null : self::whole(self::number($rule['max_qty'])),
            ];
        }
        $supplier = $terms['supplier_lead_days'] ?? null;

        return [
            'override' => is_array($lead) && ($lead['min'] ?? null) !== null && ($lead['max'] ?? null) !== null ? ['min' => self::whole(self::number($lead['min'])), 'max' => self::whole(self::number($lead['max']))] : null,
            'supplierLeadDays' => $supplier === null ? null : self::whole(self::number($supplier)),
            'expectedDate' => is_string($terms['expected_on'] ?? null) ? $terms['expected_on'] : '',
            'itemRules' => $rules,
        ];
    }

    /**
     * The related articles per code (relatedFromFeed): fits = own list plus the articles that list this one, together =
     * bought together.
     *
     * @param  list<array<string, mixed>>  $owners  The articles, then the article groups.
     * @return array<string, Related>
     */
    private static function related(array $owners): array
    {
        $codeById = [];
        foreach ($owners as $owner) {
            $codeById[JsValue::string($owner['id'] ?? null)] = JsValue::string($owner['code'] ?? null);
        }
        $codesOf = static function (mixed $ids) use ($codeById): array {
            $codes = [];
            foreach (is_array($ids) && array_is_list($ids) ? $ids : [] as $id) {
                $code = $codeById[JsValue::string($id)] ?? '';
                if ($code !== '' && ! in_array($code, $codes, true)) {
                    $codes[] = $code;
                }
            }

            return $codes;
        };
        $result = [];
        foreach ($owners as $owner) {
            $fits = array_values(array_unique([...$codesOf($owner['related'] ?? null), ...$codesOf($owner['fitted_by'] ?? null)]));
            $together = $codesOf($owner['bought_together'] ?? null);
            if ($fits !== [] || $together !== []) {
                $result[JsValue::string($owner['code'] ?? null)] = ['fits' => $fits, 'together' => $together];
            }
        }

        return $result;
    }

    /**
     * The delivery methods as the product page reads them: the shipping setting of the feed (shippingSettingOf) after
     * sanitizeShipping, the standard setting without one.
     *
     * @return Shipping
     */
    public static function shipping(mixed $shipping): array
    {
        if (! is_array($shipping) || ! is_array($shipping['carriers'] ?? null)) {

            return [
                'carriers' => ['dpd' => self::standard('dpd', true, [['freeFrom' => 150.0, 'rates' => true]]), 'pallet' => self::standard('pallet', false, []), 'eigen' => self::standard('eigen', false, [])],
                'pickup' => self::standard('pickup', true, []),
            ];
        }
        $pickup = is_array($shipping['pickup'] ?? null) ? $shipping['pickup'] : [];
        $carriers = [];
        foreach (self::CARRIERS as $carrier) {
            $part = $shipping['carriers'][$carrier] ?? null;
            $given = is_array($part);
            $part = $given ? $part : [];
            $carriers[$carrier] = [
                // DPD is on by default (also when the feed does not name it); pallet and own transport only when switched on.
                'enabled' => $given ? ($part['enabled'] ?? null) === true : $carrier === 'dpd',
                'label' => self::label($part['label'] ?? null, self::LABELS[$carrier]),
                'lead' => self::lead($given, $part, $carrier),
                'zones' => self::zones($part['zones'] ?? null, $carrier !== 'dpd'),
            ];
        }

        return [
            'carriers' => $carriers,
            'pickup' => ['enabled' => ($pickup['enabled'] ?? null) !== false, 'label' => self::label($pickup['label'] ?? null, 'Afhalen in Nunspeet'), 'lead' => self::lead(true, $pickup, 'pickup'), 'zones' => []],
        ];
    }

    /**
     * A method as the standard setting has it (DEFAULT_CONFIG).
     *
     * @param  list<array{freeFrom: float, rates: bool}>  $zones
     * @return Method
     */
    private static function standard(string $method, bool $enabled, array $zones): array
    {
        return ['enabled' => $enabled, 'label' => self::LABELS[$method] ?? 'Afhalen in Nunspeet', 'lead' => ['min' => self::LEADS[$method][0], 'max' => self::LEADS[$method][1]], 'zones' => $zones];
    }

    /** A label (text(label, 60) || fallback). */
    private static function label(mixed $value, string $fallback): string
    {
        $text = JsValue::trim((string) preg_replace('/[\x{0000}-\x{001f}\x{007f}]+/u', ' ', $value === null ? '' : JsValue::string($value)));
        $text = mb_substr($text, 0, 60);

        return $text !== '' ? $text : $fallback;
    }

    /**
     * The lead time of a method (leadOf with sanitizeLead): the standard without a value, null for an unknown time.
     *
     * @param  array<mixed>  $part
     * @return Lead|null
     */
    private static function lead(bool $given, array $part, string $method): ?array
    {
        $standard = ['min' => self::LEADS[$method][0], 'max' => self::LEADS[$method][1]];
        if (! $given) {
            return $standard;
        }
        $lead = $part['lead_days'] ?? null;
        if (! is_array($lead) || ! array_key_exists('min', $lead) || $lead['min'] === null || $lead['min'] === '') {
            return null;
        }
        $min = JsValue::round(self::number($lead['min']));
        $max = ($lead['max'] ?? null) === null || $lead['max'] === '' ? $min : JsValue::round(self::number($lead['max']));
        if (! is_finite($min) || ! is_finite($max) || $min < 0 || $max < $min || $max > 365) {
            return $standard;
        }

        return ['min' => (int) $min, 'max' => (int) $max];
    }

    /**
     * The zones of a method (sanitizeZones): a valid, unique country, the free-from amount and whether it has rates.
     *
     * @return list<array{freeFrom: float, rates: bool}>
     */
    private static function zones(mixed $raw, bool $withQuantity): array
    {
        $zones = [];
        $countries = [];
        foreach (array_slice(is_array($raw) && array_is_list($raw) ? $raw : [], 0, 30) as $zone) {
            $zone = is_array($zone) ? $zone : [];
            $country = mb_strtoupper(mb_substr(JsValue::trim((string) preg_replace('/[\x{0000}-\x{001f}\x{007f}]+/u', ' ', ($zone['country'] ?? null) === null ? '' : JsValue::string($zone['country']))), 0, 2));
            if (preg_match('/^[A-Z]{2}$/', $country) !== 1 || in_array($country, $countries, true)) {
                continue;
            }
            $countries[] = $country;
            $freeFrom = self::euros($zone['free_from_cents'] ?? null);
            $zones[] = [
                'freeFrom' => $freeFrom > 0 && $freeFrom <= 100000 ? JsValue::round($freeFrom * 100) / 100 : 0.0,
                'rates' => self::hasTier($zone['tiers'] ?? null, 'up_to_grams', 1000) || ($withQuantity && self::hasTier($zone['qty_tiers'] ?? null, 'up_to_qty', 10000)),
            ];
        }

        return $zones;
    }

    /** Whether a list of rates has at least one valid rate (sanitizeTiers/sanitizeQtyTiers is not empty). */
    private static function hasTier(mixed $tiers, string $field, int $maxPrice): bool
    {
        foreach (array_slice(is_array($tiers) && array_is_list($tiers) ? $tiers : [], 0, 20) as $tier) {
            $tier = is_array($tier) ? $tier : [];
            $upTo = JsValue::round(self::number($tier[$field] ?? null));
            $price = self::euros($tier['price_cents'] ?? null);
            if (is_finite($upTo) && $upTo >= 1 && $upTo <= 1000000 && JsValue::round($price * 100) / 100 <= $maxPrice) {
                return true;
            }
        }

        return false;
    }

    /** Math.round(Number(cents) || 0) / 100. */
    private static function euros(mixed $cents): float
    {
        $number = self::number($cents);

        return is_nan($number) ? 0.0 : JsValue::round($number) / 100;
    }

    /** Number(value). */
    public static function number(mixed $value): float
    {
        return match (true) {
            is_int($value), is_float($value) => (float) $value,
            is_bool($value) => $value ? 1.0 : 0.0,
            $value === null => 0.0,
            is_string($value) => JsValue::number($value),
            default => NAN,
        };
    }

    /** A whole float as an int (JSON writes 12, not 12.0). */
    public static function whole(float $value): int|float
    {
        return is_finite($value) && floor($value) === $value && abs($value) < 1e15 ? (int) $value : $value;
    }
}
