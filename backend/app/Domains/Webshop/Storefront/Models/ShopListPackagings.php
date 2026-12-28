<?php

namespace App\Domains\Webshop\Storefront\Models;

/**
 * The packagings (box, pallet) a visitor may choose on the cards of a list page, with the price per packaging and the
 * piece price (port of packagingsForMany in storefront.js with packagingsOf/packagingPricesOf of
 * api-storefront-data.js, Melding: TAK-0183). The prices come from the catalogue feed, as the storefront took them:
 * the guest price, or the business price for a business customer. A staff member also sees the packagings for business
 * customers, labelled "(alleen zakelijk)" at the business price (TAK-0135); such a choice is display-only.
 *
 * @phpstan-import-type Flags from ShopPageState
 */
final class ShopListPackagings
{
    /** The stock the shop counts as "enough" for an article without stock management. */
    private const float UNLIMITED = 9999.0;

    /**
     * The choices per article code, smallest first (a code without choices is left out).
     *
     * @param  list<string>  $codes  Article codes (of products without subartikelen).
     * @param  array<string, array<string, mixed>>  $articles  The feed articles by code.
     * @param  Flags  $shop  The shop flags of this visitor.
     * @param  string  $vatChoice  The visitor's own VAT choice ('incl', 'excl' or empty).
     * @return array<string, list<array<string, mixed>>>
     */
    public static function of(array $codes, array $articles, array $shop, string $vatChoice): array
    {
        if (! $shop['ordering'] || $codes === []) {
            return [];
        }
        $business = $shop['business'];
        $wholesale = $shop['wholesale'];
        $staff = ! $business && $shop['staff'];
        $visible = [];
        $staffOnly = [];
        foreach ($codes as $code) {
            $packagings = self::packagingsOf($articles[$code] ?? null);
            $shown = array_values(array_filter($packagings, static fn (array $packaging): bool => self::visibleFor($packaging['audience'], $business, $wholesale)));
            if ($shown !== []) {
                $visible[$code] = $shown;
            }
            $extra = $staff ? array_values(array_filter($packagings, static fn (array $packaging): bool => ! in_array($packaging, $shown, true) && self::visibleFor($packaging['audience'], true, false))) : [];
            if ($extra !== []) {
                $staffOnly[$code] = $extra;
            }
        }
        $result = [];
        if ($visible !== []) {
            self::addChoices($result, $visible, $articles, $business, $vatChoice, '');
        }
        if ($staffOnly !== []) {
            self::addChoices($result, $staffOnly, $articles, true, $vatChoice, '(alleen zakelijk)');
        }

        return $result;
    }

    /**
     * Adds the priced choices of a set of articles (addChoices with priceSet).
     *
     * @param  array<string, list<array<string, mixed>>>  $result
     * @param  array<string, list<array{code: string, name: mixed, factor: float|int, audience: mixed}>>  $byCode
     * @param  array<string, array<string, mixed>>  $articles
     */
    private static function addChoices(array &$result, array $byCode, array $articles, bool $business, string $vatChoice, string $label): void
    {
        // The prices of one set are excl. VAT for the business group; the visitor's own choice wins (VatDisplay.showsExcl).
        $excl = $vatChoice === 'incl' || $vatChoice === 'excl' ? $vatChoice === 'excl' : $business;
        foreach ($byCode as $code => $packagings) {
            $article = $articles[$code] ?? null;
            if ($article === null) {
                continue;
            }
            $available = self::availableOf($article);
            $base = self::priceOf($business ? ($article['business'] ?? null) : ($article['price'] ?? null), true);
            $choices = [];
            foreach ($packagings as $packaging) {
                $match = self::feedPackaging($article, $packaging['code']);
                $price = $match === null ? null : self::priceOf($business ? ($match['business'] ?? null) : ($match['price'] ?? null), false);
                if ($price === null) {
                    continue;
                }
                $lineAvailable = $available === self::UNLIMITED ? self::UNLIMITED : floor($available / self::number($match['factor'] ?? null));
                $choices[] = [
                    'packCode' => $packaging['code'], 'cartCode' => JsValue::string($article['code'] ?? null).'@'.JsValue::string($match['code'] ?? null),
                    'name' => $label !== '' ? JsValue::string($packaging['name']).' '.$label : $packaging['name'], 'factor' => $packaging['factor'],
                    'price' => $excl ? $price['excl'] : $price['incl'], 'priceIncl' => $price['incl'], 'unitPrice' => $excl ? $base['excl'] : $base['incl'],
                    'inStock' => $lineAvailable >= 1, 'staffOnly' => $label !== '',
                ];
            }
            if ($choices !== []) {
                $all = [...($result[$code] ?? []), ...$choices];
                usort($all, static fn (array $left, array $right): int => self::number($left['factor']) <=> self::number($right['factor']));
                $result[$code] = $all;
            }
        }
    }

    /**
     * The packagings of a feed article, smallest first, then by code (packagingsOf).
     *
     * @param  array<string, mixed>|null  $article
     * @return list<array{code: string, name: mixed, factor: float|int, audience: mixed}>
     */
    private static function packagingsOf(?array $article): array
    {
        $packagings = [];
        foreach ($article !== null && is_array($article['packagings'] ?? null) ? $article['packagings'] : [] as $packaging) {
            if (is_array($packaging)) {
                $factor = self::number($packaging['factor'] ?? null);
                $packagings[] = ['code' => JsValue::string($packaging['code'] ?? null), 'name' => $packaging['name'] ?? null, 'factor' => floor($factor) === $factor && is_finite($factor) ? (int) $factor : $factor, 'audience' => $packaging['audience'] ?? null];
            }
        }
        usort($packagings, static fn (array $left, array $right): int => ($left['factor'] <=> $right['factor']) ?: JsValue::compare($left['code'], $right['code']));

        return $packagings;
    }

    /**
     * The packaging of the article with this code, case-insensitive (the first match).
     *
     * @param  array<string, mixed>  $article
     * @return array<string, mixed>|null
     */
    private static function feedPackaging(array $article, string $code): ?array
    {
        foreach (is_array($article['packagings'] ?? null) ? $article['packagings'] : [] as $packaging) {
            if (is_array($packaging) && mb_strtoupper(JsValue::string($packaging['code'] ?? null)) === mb_strtoupper($code)) {
                /** @var array<string, mixed> $packaging */
                return $packaging;
            }
        }

        return null;
    }

    /**
     * A price block of the feed in euros (euros()); null when the block is missing and $always is false.
     *
     * @return ($always is true ? array{excl: float|int, incl: float|int} : array{excl: float|int, incl: float|int}|null)
     */
    private static function priceOf(mixed $block, bool $always): ?array
    {
        if (! is_array($block)) {
            return $always ? ['excl' => 0, 'incl' => 0] : null;
        }

        return ['excl' => self::euros($block['excl_cents'] ?? null), 'incl' => self::euros($block['incl_cents'] ?? null)];
    }

    /** Math.round(Number(cents) || 0) / 100. */
    private static function euros(mixed $cents): float|int
    {
        $number = self::number($cents);
        $value = JsValue::round(is_nan($number) ? 0.0 : $number) / 100;

        return floor($value) === $value ? (int) $value : $value;
    }

    /**
     * The free stock of a feed article: the stock when it is managed, otherwise "enough".
     *
     * @param  array<string, mixed>  $article
     */
    private static function availableOf(array $article): float
    {
        $stock = is_array($article['stock'] ?? null) ? $article['stock'] : [];
        // Shown as "Niet leverbaar": no packaging either, whatever is left in stock (Melding: TAK-0533).
        if (($stock['display'] ?? null) === 'niet_leverbaar') {
            return 0.0;
        }
        if (! JsValue::truthy($stock['managed'] ?? null)) {
            return self::UNLIMITED;
        }
        $available = self::number($stock['available'] ?? null);

        return is_nan($available) ? 0.0 : $available;
    }

    /** Whether a packaging is shown to a customer group (visibleFor in packagings.js). */
    private static function visibleFor(mixed $audience, bool $business, bool $wholesale): bool
    {
        if ($audience === 'iedereen') {
            return true;
        }
        if ($audience === 'zakelijk') {
            return $business;
        }

        return $business && $wholesale;
    }

    /** Number(value). */
    private static function number(mixed $value): float
    {
        return match (true) {
            is_int($value), is_float($value) => (float) $value,
            is_string($value) => JsValue::number($value),
            is_bool($value) => $value ? 1.0 : 0.0,
            $value === null => 0.0,
            default => NAN,
        };
    }
}
