<?php

namespace App\Domains\Webshop;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Articles\SeriesVariants\SeriesVariant;
use App\Domains\PriceAgreements\CustomerPriceRules;
use App\Domains\PriceAgreements\PriceAgreementDirectory;
use App\Domains\PriceAgreements\Resolution;
use App\Support\Money;

/**
 * The price rules of the webshop (ADR 0045), the only place where the shop's prices are computed (ADR 0016).
 * Port of priceCart in hub/backend/src/webshop/web-orders.js, in whole cents:
 *
 * - private customer: the sale price, with an active promo; never a business price;
 * - business price of the catalogue: the own business price of the article, otherwise the sale price; never more than
 *   the private promo price;
 * - wholesale terms: over the same base price the highest of tier and fixed customer discount (never added up), plus
 *   pack size and minimum;
 * - packaging: its own price (no discount), otherwise factor x the unit price with the customer discount (no tier).
 *
 * A business customer with a customer card is priced with its Prijsafspraken instead (ADR 0150, CustomerPriceRules):
 * the winning rule on the gross price, settled against the private promo price and the wholesale tier. A surcharge
 * is never shown: the line then has no list price above the price, no discount and no promo. The former discounts per
 * category (table shop_category_discounts) are no longer read (Melding: TAK-0469).
 *
 * @phpstan-import-type OrderableArticle from ArticleDirectory
 * @phpstan-import-type PackagingRow from ArticleDirectory
 *
 * @phpstan-type PricedLine array{article_id: string, code: string, base_code: string, name: string, unit: string, qty: int, vat_rate: int, unit_excl_cents: int, unit_incl_cents: int, line_excl_cents: int, line_incl_cents: int, list_excl_cents: int, discount_bp: int, discount_source: string|null, promo: array{percent: int, regular_unit_incl_cents: int}|null, packaging: array{code: string, name: string, factor: int}|null, available: int|null, enough: bool, weight_grams: int|null, wholesale: array{pack_size: int, minimum: int, problem: string|null}|null}
 * @phpstan-type Totals array{prices_excl: bool, by_rate: list<array{rate: int, excl_cents: int, vat_cents: int, incl_cents: int}>, excl_cents: int, vat_cents: int, incl_cents: int}
 * @phpstan-type PricedCart array{lines: list<PricedLine>, missing: list<string>, totals: Totals, ok: bool}
 * @phpstan-type UnitPrice array{excl_cents: int, incl_cents: int, list_excl_cents: int, discount_bp: int}
 */
final class ShopPricer
{
    /** Most lines in one cart and highest quantity per line (same as the old shop). */
    public const int MAX_LINES = 60;

    public const int MAX_QTY = 9999;

    public function __construct(
        private readonly ArticleDirectory $articles,
        private readonly StockAvailability $stock,
        private readonly PriceAgreementDirectory $agreements,
    ) {}

    /**
     * Prices a cart. Codes are article codes, or CODE@PACK for a packaging; the same code twice is added up. An old number
     * of an article counts as its code (a saved list or cart from before a code change); the line keeps the asked code.
     *
     * @param  list<array{code: string, qty: int}>  $wanted
     * @param  bool  $inShop  The customer orders this himself: what the shop shows as "Niet leverbaar" cannot be ordered,
     *                        whatever the stock says. Staff see the free stock as it is.
     * @return PricedCart
     */
    public function price(array $wanted, Buyer $buyer, ?string $today = null, bool $inShop = false): array
    {
        $today ??= Promo::today();
        $quantities = self::normalize($wanted);
        $codes = array_keys($quantities);
        $baseCodes = [];
        foreach ($codes as $code) {
            $baseCodes[$code] = true;
            $baseCodes[self::split($code)[0]] = true;
        }

        $byCode = $this->rowsByCode(array_map('strval', array_keys($baseCodes)));

        // An article code that itself contains @ keeps working: the whole code wins, otherwise it is split.
        $resolve = fn (string $code): array => isset($byCode[$code]) ? [$code, ''] : self::split($code);

        $packagedIds = [];
        foreach ($codes as $code) {
            [$base, $pack] = $resolve($code);
            if ($pack !== '' && isset($byCode[$base])) {
                $packagedIds[$byCode[$base]['article']['id']] = true;
            }
        }
        $packagingOf = [];
        foreach ($this->articles->packagings(array_map('strval', array_keys($packagedIds))) as $packaging) {
            $packagingOf[$packaging['article_id'].'|'.$packaging['code']] = $packaging;
        }

        $rules = $buyer->hasAgreements() ? $this->agreements->rulesFor($buyer->customerId, $buyer->priceGroupId, $today) : null;
        $stock = $this->stock->available(array_values(array_map(fn (array $row): string => $row['article']['id'], $byCode)));

        $lines = [];
        $missing = [];
        foreach ($codes as $code) {
            [$base, $pack] = $resolve($code);
            $row = $byCode[$base] ?? null;
            if ($row === null) {
                $missing[] = $code;

                continue;
            }
            $packaging = $pack === '' ? null : ($packagingOf[$row['article']['id'].'|'.$pack] ?? null);
            // An unknown, switched-off or hidden packaging can no longer be bought.
            if ($pack !== '' && ($packaging === null || ! $buyer->sees($packaging['audience']))) {
                $missing[] = $code;

                continue;
            }
            $lines[] = $this->line($code, $quantities[$code], $row['article'], $row['terms'], $packaging, $buyer, $stock, $today, $rules);
        }
        if ($inShop) {
            $lines = $this->withoutUndeliverable($lines);
        }
        $lines = self::checkCombinedStock($lines, $stock);

        $ok = $lines !== [] && $missing === [];
        foreach ($lines as $line) {
            $ok = $ok && $line['enough'] && ($line['wholesale']['problem'] ?? null) === null;
        }

        return ['lines' => $lines, 'missing' => $missing, 'totals' => self::totals($lines, $buyer->isBusiness()), 'ok' => $ok];
    }

    /**
     * What a buyer pays per unit for articles and packagings at given quantities, computed as a cart line of that
     * quantity (without stock): the shop shows a business customer the prices of its own Prijsafspraken, the same as the
     * cart (Melding: TAK-0332). A code that is not published, or a packaging the buyer may not buy, is left out.
     *
     * @param  array<string, list<int>>  $quantities  cart code (CODE or CODE@PACK) => the quantities to price
     * @return array<string, array<int, UnitPrice>>
     */
    public function unitPrices(array $quantities, Buyer $buyer, ?string $today = null): array
    {
        $baseCodes = [];
        foreach (array_keys($quantities) as $code) {
            $baseCodes[self::split((string) $code)[0]] = true;
        }
        $rows = $this->published($this->articles->orderable(codes: array_map('strval', array_keys($baseCodes))));

        return $this->unitPricesOf($rows, $quantities, $buyer, $today ?? Promo::today());
    }

    /**
     * The prices of one piece for a business customer with Prijsafspraken (Melding: TAK-0332): every published article
     * and each of its packagings the customer may buy, as the cart prices them. Empty for any other buyer: the shop then
     * shows the catalogue prices, which are the same for everyone.
     *
     * @return array<string, array{business: array{excl_cents: int, incl_cents: int, list_excl_cents: int, category_discount_bp: int}, packagings: array<string, array{excl_cents: int, incl_cents: int}>}>
     */
    public function customerCatalogue(Buyer $buyer, ?string $today = null): array
    {
        if (! $buyer->hasAgreements()) {
            return [];
        }
        $today ??= Promo::today();
        $rows = $this->published($this->articles->orderable());
        $codeOf = [];
        foreach ($rows as $row) {
            $codeOf[$row['article']['id']] = $row['article']['code'];
        }
        $articleQuantities = array_fill_keys(array_values($codeOf), [1]);
        $packQuantities = [];
        $packOf = [];
        foreach ($this->articles->packagings(array_keys($codeOf)) as $packaging) {
            $cartCode = $codeOf[$packaging['article_id']].'@'.$packaging['code'];
            $packQuantities[$cartCode] = [1];
            $packOf[$cartCode] = [$codeOf[$packaging['article_id']], $packaging['code']];
        }

        $catalogue = [];
        $packPrices = [];
        // Joined with +: PHP keeps an all-digit code as a number, and spreading would renumber it.
        foreach ($this->unitPricesOf($rows, $articleQuantities + $packQuantities, $buyer, $today) as $code => $byQuantity) {
            $price = $byQuantity[1];
            if (isset($packOf[$code])) {
                $packPrices[$code] = $price;

                continue;
            }
            $catalogue[$code] = [
                'business' => ['excl_cents' => $price['excl_cents'], 'incl_cents' => $price['incl_cents'], 'list_excl_cents' => $price['list_excl_cents'], 'category_discount_bp' => $price['discount_bp']],
                'packagings' => [],
            ];
        }
        foreach ($packPrices as $cartCode => $price) {
            [$base, $pack] = $packOf[$cartCode];
            if (isset($catalogue[$base])) {
                $catalogue[$base]['packagings'][$pack] = ['excl_cents' => $price['excl_cents'], 'incl_cents' => $price['incl_cents']];
            }
        }

        return $catalogue;
    }

    /**
     * @param  list<array{article: OrderableArticle, terms: ShopArticleTerms}>  $rows  the published articles
     * @param  array<string, list<int>>  $quantities
     * @return array<string, array<int, UnitPrice>>
     */
    private function unitPricesOf(array $rows, array $quantities, Buyer $buyer, string $today): array
    {
        $byCode = self::keyed($rows);
        $resolve = function (string $code) use ($byCode): array {
            $upper = mb_strtoupper($code);

            return isset($byCode[$upper]) ? [$upper, ''] : self::split($upper);
        };
        $packagedIds = [];
        foreach (array_keys($quantities) as $code) {
            [$base, $pack] = $resolve((string) $code);
            if ($pack !== '' && isset($byCode[$base])) {
                $packagedIds[$byCode[$base]['article']['id']] = true;
            }
        }
        $packagingOf = [];
        foreach ($this->articles->packagings(array_map('strval', array_keys($packagedIds))) as $packaging) {
            $packagingOf[$packaging['article_id'].'|'.$packaging['code']] = $packaging;
        }
        $rules = $buyer->hasAgreements() ? $this->agreements->rulesFor($buyer->customerId, $buyer->priceGroupId, $today) : null;

        $prices = [];
        foreach ($quantities as $code => $wanted) {
            $code = (string) $code;
            [$base, $pack] = $resolve($code);
            $row = $byCode[$base] ?? null;
            $packaging = $pack === '' || $row === null ? null : ($packagingOf[$row['article']['id'].'|'.$pack] ?? null);
            if ($row === null || ($pack !== '' && ($packaging === null || ! $buyer->sees($packaging['audience'])))) {
                continue;
            }
            foreach ($wanted as $qty) {
                $qty = max(1, min(self::MAX_QTY, $qty));
                $line = $this->line($code, $qty, $row['article'], $row['terms'], $packaging, $buyer, [], $today, $rules);
                $prices[$code][$qty] = ['excl_cents' => $line['unit_excl_cents'], 'incl_cents' => $line['unit_incl_cents'], 'list_excl_cents' => $line['list_excl_cents'], 'discount_bp' => $line['discount_bp']];
            }
        }

        return $prices;
    }

    /**
     * The published articles behind these codes, keyed by the code in capitals; a code that no article has any more is
     * looked up among the old numbers (Melding: TAK-0533).
     *
     * @param  list<string>  $codes
     * @return array<string, array{article: OrderableArticle, terms: ShopArticleTerms}>
     */
    private function rowsByCode(array $codes): array
    {
        $byCode = self::keyed($this->published($this->articles->orderable(codes: $codes)));
        $oldNumbers = $this->articles->idsByOldNumber(array_values(array_filter($codes, fn (string $code): bool => ! isset($byCode[$code]))));
        if ($oldNumbers === []) {
            return $byCode;
        }
        $byId = [];
        foreach ($this->published($this->articles->orderable(ids: array_values($oldNumbers))) as $row) {
            $byId[$row['article']['id']] = $row;
        }
        foreach ($oldNumbers as $oldNumber => $id) {
            if (isset($byId[$id])) {
                $byCode[$oldNumber] = $byId[$id];
            }
        }

        return $byCode;
    }

    /**
     * @param  list<array{article: OrderableArticle, terms: ShopArticleTerms}>  $rows
     * @return array<string, array{article: OrderableArticle, terms: ShopArticleTerms}>
     */
    private static function keyed(array $rows): array
    {
        $byCode = [];
        foreach ($rows as $row) {
            $byCode[mb_strtoupper($row['article']['code'])] = $row;
        }

        return $byCode;
    }

    /**
     * What the shop shows as "Niet leverbaar" has nothing to order, also when stock is left or not kept.
     *
     * @param  list<PricedLine>  $lines
     * @return list<PricedLine>
     */
    private function withoutUndeliverable(array $lines): array
    {
        $gone = $this->undeliverable($lines);
        foreach ($lines as $index => $line) {
            if (in_array($line['code'], $gone, true)) {
                $lines[$index]['available'] = 0;
                $lines[$index]['enough'] = false;
            }
        }

        return $lines;
    }

    /**
     * The codes of priced lines whose article the shop shows as "Niet leverbaar" (Melding: TAK-0533). A customer can never
     * order these; an article that is only out of stock is not among them.
     *
     * @param  list<PricedLine>  $lines
     * @return list<string>
     */
    public function undeliverable(array $lines): array
    {
        $displays = $this->articles->stockDisplays(array_values(array_unique(array_column($lines, 'article_id'))));

        return array_column(array_filter($lines, static fn (array $line): bool => ($displays[$line['article_id']]['display'] ?? '') === 'niet_leverbaar'), 'code');
    }

    /**
     * Merges the wanted lines: codes in capitals, whole quantities from 1, at most MAX_QTY per code and MAX_LINES codes.
     *
     * @param  list<array{code: string, qty: int}>  $wanted
     * @return array<string, int>
     */
    public static function normalize(array $wanted): array
    {
        $quantities = [];
        foreach ($wanted as $line) {
            $code = mb_strtoupper(trim($line['code']));
            if ($code === '' || $line['qty'] < 1) {
                continue;
            }
            if (! isset($quantities[$code]) && count($quantities) >= self::MAX_LINES) {
                continue;
            }
            $quantities[$code] = min(self::MAX_QTY, ($quantities[$code] ?? 0) + $line['qty']);
        }

        return $quantities;
    }

    /**
     * Splits a cart code into article code and packaging code (CODE@PAL).
     *
     * @return array{0: string, 1: string}
     */
    public static function split(string $code): array
    {
        $at = strpos($code, '@');

        return $at === false ? [$code, ''] : [substr($code, 0, $at), substr($code, $at + 1)];
    }

    /**
     * Only the articles that are published in the shop, each with its terms. One that was added from a PDF waits for an own code
     * (Melding: TAK-0639).
     *
     * @param  list<OrderableArticle>  $articles
     * @return list<array{article: OrderableArticle, terms: ShopArticleTerms}>
     */
    public function published(array $articles): array
    {
        if ($articles === []) {
            return [];
        }
        $terms = ShopArticleTerms::query()->select(ShopArticleTerms::COLUMNS)
            ->where('published', true)
            ->whereIn('article_id', array_map(fn (array $article): string => $article['id'], $articles))
            ->get()->keyBy('article_id');
        $waiting = SeriesVariant::withTemporaryCode(array_column($articles, 'code', 'id'));
        $rows = [];
        foreach ($articles as $article) {
            $found = $terms->get($article['id']);
            if ($found instanceof ShopArticleTerms && ! isset($waiting[$article['id']])) {
                $rows[] = ['article' => $article, 'terms' => $found];
            }
        }

        return $rows;
    }

    /**
     * The price of one article for a business customer without wholesale terms, as shown in the catalogue.
     *
     * @param  OrderableArticle  $article
     * @return array{excl_cents: int, incl_cents: int, list_excl_cents: int, category_discount_bp: int}
     */
    public static function businessPrice(array $article, ?Promo $promo, string $today): array
    {
        $list = $article['business_price_cents'] ?? $article['sale_price_cents'];
        $price = $list;
        $applied = Promo::apply($article['sale_price_cents'], $promo, $today);
        if ($applied['lowered']) {
            $price = min($price, $applied['price']);
        }

        return ['excl_cents' => $price, 'incl_cents' => Money::incl($price, $article['vat_rate']), 'list_excl_cents' => $list, 'category_discount_bp' => 0];
    }

    /**
     * The price of one piece of a packaging for a buyer, as shown in the catalogue (ADR 0060); null when the buyer
     * may not see that packaging. Same rules as a cart line of quantity 1, without stock.
     *
     * @param  OrderableArticle  $article
     * @param  PackagingRow  $packaging
     * @return array{excl_cents: int, incl_cents: int}|null
     */
    public function packagingPrice(array $article, ShopArticleTerms $terms, array $packaging, Buyer $buyer, string $today): ?array
    {
        if (! $buyer->sees($packaging['audience'])) {
            return null;
        }
        $line = $this->line($article['code'].'@'.$packaging['code'], 1, $article, $terms, $packaging, $buyer, [], $today);

        return ['excl_cents' => $line['unit_excl_cents'], 'incl_cents' => $line['unit_incl_cents']];
    }

    /**
     * @param  OrderableArticle  $article
     * @param  PackagingRow|null  $packaging
     * @param  array<string, int>  $stock
     * @param  CustomerPriceRules|null  $rules  the Prijsafspraken of a business customer with a customer card
     * @return PricedLine
     */
    private function line(string $code, int $qty, array $article, ShopArticleTerms $terms, ?array $packaging, Buyer $buyer, array $stock, string $today, ?CustomerPriceRules $rules = null): array
    {
        $business = $buyer->isBusiness();
        $vatRate = $article['vat_rate'];
        $sale = $article['sale_price_cents'];
        $ownBusiness = $business && $article['business_price_cents'] !== null;
        $promo = Promo::apply($sale, $terms->promo(), $today);
        // A private customer pays the promo price; a business customer computes over the regular price.
        $itemExcl = $ownBusiness ? (int) $article['business_price_cents'] : ($business ? $sale : $promo['price']);

        $factor = $packaging['factor'] ?? 1;
        $packagingPrice = $packaging === null ? null : ($business && $packaging['business_price_cents'] !== null ? $packaging['business_price_cents'] : $packaging['sale_price_cents']);
        $listExcl = $packaging === null ? $itemExcl : ($packagingPrice ?? $itemExcl * $factor);

        $wholesale = $buyer->wholesale ? $terms->wholesale() : null;
        if ($business && $rules !== null) {
            [$unitExcl, $listExcl, $discountBp, $source] = self::agreementPrice($qty, $article, $packaging, $rules, $wholesale, $promo);
        } else {
            $discountBp = 0;
            $source = null;
            if ($wholesale !== null && $packaging === null) {
                $fromTier = $wholesale->tierDiscount($qty);
                $discountBp = max($fromTier, $buyer->wholesaleDiscountBp);
                if ($discountBp > 0) {
                    $source = $fromTier === $discountBp ? 'staffel' : 'klant';
                }
            } elseif ($packaging !== null) {
                // A packaging with its own price gets no discount; a derived one the customer discount.
                $discountBp = $packagingPrice === null ? $buyer->wholesaleDiscountBp : 0;
                if ($discountBp > 0) {
                    $source = 'klant';
                }
            }
            $unitExcl = Money::percentOff($listExcl, $discountBp);
            // Safety net: a business customer never pays more than the private promo price (not for a priced packaging).
            if ($business && $promo['lowered'] && ! ($packaging !== null && $packagingPrice !== null)) {
                $unitExcl = min($unitExcl, $promo['price'] * $factor);
            }
        }

        $unitIncl = Money::incl($unitExcl, $vatRate);
        $lineExcl = $unitExcl * $qty;
        $lineIncl = $business ? Money::incl($lineExcl, $vatRate) : $unitIncl * $qty;
        if (! $business) {
            $lineExcl = $lineIncl - Money::vatInside($lineIncl, $vatRate);
        }

        $available = null;
        if ($article['stock_managed'] && isset($stock[$article['id']])) {
            $available = intdiv(max(0, $stock[$article['id']]), $factor);
        }

        return [
            'article_id' => $article['id'],
            'code' => $code,
            'base_code' => $article['code'],
            'name' => $packaging === null ? $article['name'] : "{$article['name']} – {$packaging['name']} ({$factor} {$article['unit']})",
            'unit' => $packaging['name'] ?? $article['unit'],
            'qty' => $qty,
            'vat_rate' => $vatRate,
            'unit_excl_cents' => $unitExcl,
            'unit_incl_cents' => $unitIncl,
            'line_excl_cents' => $lineExcl,
            'line_incl_cents' => $lineIncl,
            'list_excl_cents' => $listExcl,
            'discount_bp' => $discountBp,
            'discount_source' => $source,
            'promo' => ! $business && $promo['lowered'] && ! ($packaging !== null && $packagingPrice !== null)
                ? ['percent' => $promo['percent'], 'regular_unit_incl_cents' => Money::incl($sale * $factor, $vatRate)]
                : null,
            'packaging' => $packaging === null ? null : ['code' => $packaging['code'], 'name' => $packaging['name'], 'factor' => $factor],
            'available' => $available,
            'enough' => $available === null || $available >= $qty,
            'weight_grams' => $article['weight_grams'] === null ? null : $article['weight_grams'] * $factor,
            'wholesale' => $wholesale === null ? null : ($packaging === null
                ? ['pack_size' => $wholesale->packSize, 'minimum' => $wholesale->minimum(), 'problem' => $wholesale->problem($qty)]
                : ['pack_size' => 1, 'minimum' => 1, 'problem' => null]),
        ];
    }

    /**
     * The price of a line for a business customer with Prijsafspraken (ADR 0150). The rule applies to the gross price
     * of what is sold: the sale price, or for a packaging its own sale price (otherwise factor x the sale price). A
     * packaging with its own business price keeps that price unless a custom agreement of the customer wins. The
     * customer sees a discount against the gross price; a surcharge shows as the plain price (list = price).
     *
     * @param  OrderableArticle  $article
     * @param  PackagingRow|null  $packaging
     * @param  array{price: int, lowered: bool, percent: int}  $promo  the private promo of one base unit
     * @return array{0: int, 1: int, 2: int, 3: string|null} unit price, list price, discount in basis points, source
     */
    private static function agreementPrice(int $qty, array $article, ?array $packaging, CustomerPriceRules $rules, ?WholesaleTerms $wholesale, array $promo): array
    {
        $factor = $packaging['factor'] ?? 1;
        $sale = $article['sale_price_cents'];
        $resolution = $rules->resolve($article['id'], $article['category_id'], $article['no_customer_discount'], $article['business_price_cents']);
        $gross = $packaging === null ? $sale : ($packaging['sale_price_cents'] ?? $sale * $factor);

        $ownPackagingPrice = $packaging['business_price_cents'] ?? null;
        $customerRule = in_array($resolution->source, [Resolution::CUSTOMER_ARTICLE, Resolution::CUSTOMER_CATEGORY], true);
        if ($ownPackagingPrice !== null && ! $customerRule) {
            return [$ownPackagingPrice, $ownPackagingPrice, 0, null];
        }

        // A packaging with its own sale price has no promo; the tier only counts for loose pieces.
        $promoCents = $promo['lowered'] && ($packaging === null || $packaging['sale_price_cents'] === null) ? $promo['price'] * $factor : null;
        $tierBp = $wholesale !== null && $packaging === null ? $wholesale->tierDiscount($qty) : 0;
        $settled = $resolution->settle($gross, $promoCents, $tierBp, $factor);
        $price = $settled['price_cents'];

        // An own business price is the list price itself (as before Prijsafspraken); a surcharge is never shown.
        if ($settled['surcharge'] || $settled['source'] === Resolution::BUSINESS_PRICE || $price >= $gross) {
            return [$price, $price, 0, null];
        }
        $discountBp = Money::mulDiv($gross - $price, Money::WHOLE_BP, $gross);

        return [$price, $gross, $discountBp, match ($settled['source']) {
            Resolution::TIER => 'staffel',
            Resolution::PROMO => 'actie',
            Resolution::GROUP => 'categorie',
            default => 'klant',
        }];
    }

    /**
     * The same article in several lines (pieces and a pallet): the stock must be enough for all lines together.
     *
     * @param  list<PricedLine>  $lines
     * @param  array<string, int>  $stock  free stock in the base unit
     * @return list<PricedLine>
     */
    private static function checkCombinedStock(array $lines, array $stock): array
    {
        $demand = [];
        foreach ($lines as $line) {
            $demand[$line['article_id']] = ($demand[$line['article_id']] ?? 0) + $line['qty'] * ($line['packaging']['factor'] ?? 1);
        }
        foreach ($lines as $index => $line) {
            if ($line['available'] === null || ! $line['enough']) {
                continue;
            }
            $lines[$index]['enough'] = ($stock[$line['article_id']] ?? 0) >= $demand[$line['article_id']];
        }

        return $lines;
    }

    /**
     * Totals per VAT rate. Business prices are excluding VAT, so the VAT is computed over the sum excluding VAT;
     * private prices include VAT, so the VAT is taken out of the sum including VAT.
     *
     * @param  list<PricedLine>  $lines
     * @return Totals
     */
    public static function totals(array $lines, bool $pricesExcl): array
    {
        $sums = [];
        foreach ($lines as $line) {
            $sums[$line['vat_rate']] = ($sums[$line['vat_rate']] ?? 0) + ($pricesExcl ? $line['line_excl_cents'] : $line['line_incl_cents']);
        }
        krsort($sums);
        $rows = [];
        foreach ($sums as $rate => $sum) {
            $vat = $pricesExcl ? Money::vatOf($sum, $rate) : Money::vatInside($sum, $rate);
            $excl = $pricesExcl ? $sum : $sum - $vat;
            $rows[] = ['rate' => $rate, 'excl_cents' => $excl, 'vat_cents' => $vat, 'incl_cents' => $excl + $vat];
        }

        return [
            'prices_excl' => $pricesExcl,
            'by_rate' => $rows,
            'excl_cents' => array_sum(array_column($rows, 'excl_cents')),
            'vat_cents' => array_sum(array_column($rows, 'vat_cents')),
            'incl_cents' => array_sum(array_column($rows, 'incl_cents')),
        ];
    }
}
