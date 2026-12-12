<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Reads a price list of a supplier (ADR 0035, from the old TAK-0015). Each row is matched to an article on the
 * supplier's article number, then the EAN, then our own code; an unknown code is never linked automatically (it is
 * skipped). Purchase price = net price, or gross x (1 - discount) with the discount of this list or the supplier's
 * default. The price goes to the supplier link; for the preferred supplier (or an article without suppliers) it also
 * becomes the purchase price of the article, after which the sale price follows the factor. A backup supplier never
 * changes article prices. An article price changed by hand since the previous list is only overwritten on request.
 *
 * Open (ADR 0035): an effective date in the future, discount rules per category or article, linking or creating
 * articles for unknown codes, archiving articles that vanished from the list.
 */
final class PriceListImport
{
    public const int MAX_ROWS = 5000;

    /** The fields of a price list, with the headers that are recognised automatically. */
    public const array FIELDS = [
        'supplier_sku' => ['label' => 'Artikelnummer leverancier', 'aliases' => ['artikelnummer', 'leveranciersnummer', 'bestelnummer', 'sku', 'artikelnr', 'fabrikantcode', 'typenummer']],
        'ean' => ['label' => 'EAN', 'aliases' => ['barcode', 'eancode']],
        'code' => ['label' => 'Artikelcode', 'aliases' => ['eigenartikelcode', 'eigencode']],
        'gross_price' => ['label' => 'Brutoprijs', 'aliases' => ['bruto', 'brutoinkoopprijs', 'adviesprijs', 'catalogusprijs', 'lijstprijs', 'listprijs']],
        'cost_price' => ['label' => 'Inkoopprijs', 'aliases' => ['prijs', 'netto', 'nettoprijs', 'nettoinkoopprijs', 'prijsexclbtw']],
        'order_qty' => ['label' => 'Bestelhoeveelheid', 'aliases' => ['verpakkingseenheid', 'minimaleafname', 'bestelmultiple']],
        'lead_days' => ['label' => 'Levertijd (dagen)', 'aliases' => ['levertijd']],
        'name' => ['label' => 'Omschrijving', 'aliases' => ['naam', 'artikelomschrijving', 'type']],
    ];

    public function __construct(private readonly PurchasePrices $articles) {}

    /**
     * Checks a price list without writing anything: per row nieuw, wijzigt, ongewijzigd, onbekend or fout.
     *
     * @param  list<string>  $headers
     * @param  list<array{line: int, cells: list<string|int|float|null>}>  $rows  `line` = row number in the file
     * @param  array<string, string>|null  $mapping  field to header; null = remembered or recognised
     * @return array{mapping: array<string, string>, discount_pct: string, results: list<array<string, mixed>>, counts: array<string, int>}
     */
    public function preview(string $supplierId, ?string $defaultDiscountPct, array $headers, array $rows, ?array $mapping, ?string $discountPct): array
    {
        $plan = $this->plan($supplierId, $defaultDiscountPct, $headers, $rows, $mapping, $discountPct);
        $results = array_map(fn (array $result): array => array_diff_key($result, ['plan' => true]), $plan['results']);

        return ['mapping' => $plan['mapping'], 'discount_pct' => $plan['discount_pct'], 'results' => $results, 'counts' => $plan['counts']];
    }

    /**
     * Applies the selected rows: everything new or changed, except excluded lines and articles changed by hand (those
     * only when their line is in `overwrite`). Each row in its own transaction; a refused row is reported, the rest goes on.
     *
     * @param  list<string>  $headers
     * @param  list<array{line: int, cells: list<string|int|float|null>}>  $rows  `line` = row number in the file
     * @param  array<string, string>|null  $mapping
     * @param  list<int>  $exclude  line numbers
     * @param  list<int>  $overwrite  line numbers
     * @return array{changed: int, added: int, unchanged: int, skipped: int, failed: list<array{line: int, message: string}>}
     */
    public function apply(string $supplierId, ?string $defaultDiscountPct, array $headers, array $rows, ?array $mapping, ?string $discountPct, array $exclude, array $overwrite, string $fileName, ?string $actorId): array
    {
        $plan = $this->plan($supplierId, $defaultDiscountPct, $headers, $rows, $mapping, $discountPct);
        $excluded = array_flip($exclude);
        $overwritten = array_flip($overwrite);
        $outcome = ['changed' => 0, 'added' => 0, 'unchanged' => 0, 'skipped' => 0, 'failed' => []];
        $list = SupplierPriceList::query()->create([
            'supplier_id' => $supplierId, 'file_name' => Str::limit($fileName, 197), 'mapping' => $plan['mapping'],
            'discount_pct' => $discountPct, 'created_by' => $actorId,
        ]);

        foreach ($plan['results'] as $result) {
            $line = is_int($result['line']) ? $result['line'] : 0;
            if ($result['status'] === 'ongewijzigd') {
                $outcome['unchanged']++;

                continue;
            }
            if (! in_array($result['status'], ['nieuw', 'wijzigt'], true) || isset($excluded[$line]) || ($result['manual'] && ! isset($overwritten[$line]))) {
                $outcome['skipped']++;

                continue;
            }
            $values = $this->actionOf($result['plan']);
            if ($values === null) {
                $outcome['skipped']++;

                continue;
            }
            try {
                DB::transaction(function () use ($supplierId, $values, $list, $actorId): void {
                    $follows = $this->articles->saveSupplierPrice($values['article_id'], $supplierId, $values['sku'], $values['price'], $values['order_qty'], $values['lead_days']);
                    SupplierPrice::query()->updateOrCreate(
                        ['article_id' => $values['article_id'], 'supplier_id' => $supplierId],
                        ['price_list_id' => $list->id, 'gross_price_cents' => $values['gross'], 'discount_pct' => $values['discount'], 'cost_price_cents' => $values['price'], 'applied_at' => now()],
                    );
                    if ($follows || $values['follows']) {
                        $this->articles->recordCostPrice($values['article_id'], $values['price'], $actorId, 'prijslijst');
                    }
                });
                $outcome[$result['status'] === 'nieuw' ? 'added' : 'changed']++;
            } catch (\Throwable $error) {
                report($error);
                $outcome['failed'][] = ['line' => $line, 'message' => (is_string($result['code']) ? $result['code'] : '').': niet verwerkt.'];
            }
        }
        $list->forceFill(['changed' => $outcome['changed'], 'added' => $outcome['added'], 'skipped' => $outcome['skipped'] + count($outcome['failed'])])->save();

        return $outcome;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<array{line: int, cells: list<string|int|float|null>}>  $rows  `line` = row number in the file
     * @param  array<string, string>|null  $mapping
     * @return array{mapping: array<string, string>, discount_pct: string, results: list<array<string, mixed>>, counts: array<string, int>}
     */
    private function plan(string $supplierId, ?string $defaultDiscountPct, array $headers, array $rows, ?array $mapping, ?string $discountPct): array
    {
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['rows' => [PurchasingText::get('price_list.too_many_rows', ['max' => self::MAX_ROWS])]]);
        }
        $columns = $this->columns($supplierId, $headers, $mapping);
        if (! isset($columns['supplier_sku']) && ! isset($columns['ean']) && ! isset($columns['code'])) {
            throw ValidationException::withMessages(['mapping' => [PurchasingText::get('price_list.no_key_column')]]);
        }
        if (! isset($columns['gross_price']) && ! isset($columns['cost_price'])) {
            throw ValidationException::withMessages(['mapping' => [PurchasingText::get('price_list.no_price_column')]]);
        }
        $discount = $discountPct ?? $defaultDiscountPct ?? '0';
        $discountBasisPoints = (int) round((float) $discount * 100);

        $articles = $this->articles->allArticles();
        $links = $this->articles->supplierLinks(null);
        $lastPrices = [];
        foreach (SupplierPrice::query()->select(['article_id', 'cost_price_cents'])->where('supplier_id', $supplierId)->get() as $price) {
            $lastPrices[$price->article_id] = $price->cost_price_cents;
        }
        $byCode = [];
        $byEan = [];
        foreach ($articles as $article) {
            $byCode[Str::upper($article['code'])] = $article['id'];
            if ($article['ean'] !== null) {
                $byEan[$article['ean']] = $article['id'];
            }
        }
        $bySku = [];
        foreach ($links as $articleId => $articleLinks) {
            foreach ($articleLinks as $link) {
                if ($link['supplier_id'] === $supplierId && $link['supplier_sku'] !== '') {
                    $bySku[Str::lower($link['supplier_sku'])][] = (string) $articleId;
                }
            }
        }

        $results = [];
        $seen = [];
        $hasData = false;
        foreach ($rows as $row) {
            $cells = $row['cells'];
            $cell = function (string $field) use ($columns, $cells): string {
                $value = isset($columns[$field]) ? ($cells[$columns[$field]] ?? null) : null;

                return is_scalar($value) ? trim((string) $value) : '';
            };
            $sku = $cell('supplier_sku');
            $ean = preg_replace('/\s|\.0$/', '', $cell('ean')) ?? '';
            $code = Str::upper($cell('code'));
            if ($sku === '' && $ean === '' && $code === '' && $cell('gross_price') === '' && $cell('cost_price') === '') {
                continue;
            }
            $hasData = true;
            $result = ['line' => $row['line'], 'code' => $sku !== '' ? $sku : ($ean !== '' ? $ean : $code), 'name' => $cell('name'), 'status' => 'fout', 'manual' => false,
                'problems' => [], 'warnings' => [], 'changes' => [], 'article_id' => null, 'article_code' => null,
                'old_cost_price_cents' => null, 'new_cost_price_cents' => null, 'old_sale_price_cents' => null, 'new_sale_price_cents' => null, 'plan' => null];

            $found = [];
            if ($sku !== '') {
                $matches = $bySku[Str::lower($sku)] ?? [];
                if (count($matches) > 1) {
                    $results[] = [...$result, 'problems' => [PurchasingText::get('price_list.ambiguous_sku')]];

                    continue;
                }
                $found = $matches;
            }
            if ($ean !== '' && isset($byEan[$ean])) {
                $found[] = $byEan[$ean];
            }
            if ($code !== '' && isset($byCode[$code])) {
                $found[] = $byCode[$code];
            }
            if (count(array_unique($found)) > 1) {
                $results[] = [...$result, 'problems' => [PurchasingText::get('price_list.conflicting_keys')]];

                continue;
            }

            $numbers = $this->numbers($cell('gross_price'), $cell('cost_price'), $cell('order_qty'), $cell('lead_days'), $discountBasisPoints);
            if ($numbers['problems'] !== []) {
                $results[] = [...$result, 'problems' => $numbers['problems']];

                continue;
            }
            if ($found === []) {
                $results[] = [...$result, 'status' => 'onbekend', 'warnings' => [PurchasingText::get('price_list.unknown')]];

                continue;
            }
            $article = $articles[$found[0]];
            $result = [...$result, 'article_id' => $article['id'], 'article_code' => $article['code'], 'name' => $result['name'] !== '' ? $result['name'] : $article['name']];
            if ($article['archived'] || $article['is_group'] || isset($seen[$article['id']])) {
                $key = $article['archived'] ? 'archived' : ($article['is_group'] ? 'group' : 'twice');
                $results[] = [...$result, 'problems' => [PurchasingText::get('price_list.'.$key)]];

                continue;
            }
            $seen[$article['id']] = true;

            $articleLinks = $links[$article['id']] ?? [];
            $link = null;
            foreach ($articleLinks as $candidate) {
                if ($candidate['supplier_id'] === $supplierId) {
                    $link = $candidate;
                }
            }
            $follows = $articleLinks === [] || $articleLinks[0]['supplier_id'] === $supplierId;
            $price = $numbers['price'];
            $changes = [];
            if ($link === null) {
                $changes[] = ['label' => 'Koppeling met leverancier', 'from' => '', 'to' => $articleLinks === [] ? 'nieuw (voorkeur)' : 'nieuw (backup)'];
            } elseif ($link['cost_price_cents'] !== $price) {
                $changes[] = ['label' => 'Inkoopprijs leverancier', 'from' => $this->euro($link['cost_price_cents']), 'to' => $this->euro($price)];
            }
            if ($sku !== '' && $link !== null && $link['supplier_sku'] !== $sku) {
                $changes[] = ['label' => 'Artikelnummer leverancier', 'from' => $link['supplier_sku'], 'to' => $sku];
            }
            if ($numbers['order_qty'] !== null && ($link === null || $link['order_qty'] !== $numbers['order_qty'])) {
                $changes[] = ['label' => 'Bestelhoeveelheid', 'from' => $link === null ? '' : (string) $link['order_qty'], 'to' => (string) $numbers['order_qty']];
            }
            $warnings = [];
            $newSale = null;
            if ($follows && $article['cost_price_cents'] !== $price) {
                $changes[] = ['label' => 'Inkoopprijs artikel', 'from' => $this->euro($article['cost_price_cents']), 'to' => $this->euro($price)];
                if ($article['price_mode'] === 'factor') {
                    $newSale = $this->articles->salePriceFor($article['id'], $price);
                    if ($newSale !== null && $newSale !== $article['sale_price_cents']) {
                        $changes[] = ['label' => 'Verkoopprijs', 'from' => $this->euro($article['sale_price_cents']), 'to' => $this->euro($newSale)];
                    }
                } else {
                    $warnings[] = PurchasingText::get('price_list.fixed_price');
                }
            } elseif (! $follows) {
                $warnings[] = PurchasingText::get('price_list.backup');
            }
            $last = $lastPrices[$article['id']] ?? null;
            $manual = $follows && $last !== null && $article['cost_price_cents'] !== null && $article['cost_price_cents'] !== $last;
            if ($manual) {
                $warnings[] = PurchasingText::get('price_list.manual');
            }

            $results[] = [...$result,
                'status' => $link === null ? 'nieuw' : ($changes === [] ? 'ongewijzigd' : 'wijzigt'),
                'manual' => $manual, 'warnings' => $warnings, 'changes' => $changes,
                'old_cost_price_cents' => $article['cost_price_cents'], 'new_cost_price_cents' => $follows ? $price : $article['cost_price_cents'],
                'old_sale_price_cents' => $article['sale_price_cents'], 'new_sale_price_cents' => $newSale,
                'plan' => ['article_id' => $article['id'], 'sku' => $sku, 'price' => $price, 'gross' => $numbers['gross'], 'discount' => $numbers['discount'],
                    'order_qty' => $numbers['order_qty'], 'lead_days' => $numbers['lead_days'], 'follows' => $follows],
            ];
        }
        if (! $hasData) {
            throw ValidationException::withMessages(['rows' => [PurchasingText::get('price_list.no_rows')]]);
        }

        $counts = ['nieuw' => 0, 'wijzigt' => 0, 'ongewijzigd' => 0, 'onbekend' => 0, 'fout' => 0];
        foreach ($results as $result) {
            $counts[$result['status']]++;
        }
        $names = [];
        foreach ($columns as $field => $column) {
            $names[$field] = $headers[$column];
        }

        return ['mapping' => $names, 'discount_pct' => number_format($discountBasisPoints / 100, 2, '.', ''), 'results' => $results, 'counts' => $counts];
    }

    /**
     * Field to column number: the given choice, else the remembered choice of this supplier (when it still fits), else
     * recognition on the headers.
     *
     * @param  list<string>  $headers
     * @param  array<string, string>|null  $mapping
     * @return array<string, int>
     */
    private function columns(string $supplierId, array $headers, ?array $mapping): array
    {
        $normalized = array_map(fn (string $header): string => $this->normalize($header), $headers);
        $lookup = function (array $choice) use ($normalized): array {
            $columns = [];
            foreach ($choice as $field => $header) {
                if (! is_string($field) || ! isset(self::FIELDS[$field]) || ! is_string($header) || $header === '') {
                    continue;
                }
                $index = array_search($this->normalize($header), $normalized, true);
                if (is_int($index)) {
                    $columns[$field] = $index;
                }
            }

            return $columns;
        };
        if ($mapping !== null) {
            return $lookup($mapping);
        }
        $remembered = SupplierPriceList::query()->select(['id', 'mapping', 'created_at'])->where('supplier_id', $supplierId)->latest()->first();
        if ($remembered !== null) {
            $known = $lookup($remembered->mapping);
            if ((isset($known['supplier_sku']) || isset($known['ean']) || isset($known['code'])) && (isset($known['gross_price']) || isset($known['cost_price']))) {
                return $known;
            }
        }
        $columns = [];
        foreach (self::FIELDS as $field => $definition) {
            $names = [$this->normalize($definition['label']), ...$definition['aliases']];
            foreach ($normalized as $index => $header) {
                if (in_array($header, $names, true) && ! in_array($index, $columns, true)) {
                    $columns[$field] = $index;
                    break;
                }
            }
        }

        return $columns;
    }

    /**
     * The write action of a checked row, read back with its types (the results also go to the screen as loose arrays).
     *
     * @return array{article_id: string, sku: string, price: int, gross: int|null, discount: string|null, order_qty: int|null, lead_days: int|null, follows: bool}|null
     */
    private function actionOf(mixed $plan): ?array
    {
        if (! is_array($plan)) {
            return null;
        }
        $articleId = $plan['article_id'] ?? null;
        $price = $plan['price'] ?? null;
        if (! is_string($articleId) || ! is_int($price)) {
            return null;
        }
        $optionalInt = static fn (mixed $value): ?int => is_int($value) ? $value : null;
        $sku = $plan['sku'] ?? null;
        $discount = $plan['discount'] ?? null;

        return [
            'article_id' => $articleId,
            'sku' => is_string($sku) ? $sku : '',
            'price' => $price,
            'gross' => $optionalInt($plan['gross'] ?? null),
            'discount' => is_string($discount) ? $discount : null,
            'order_qty' => $optionalInt($plan['order_qty'] ?? null),
            'lead_days' => $optionalInt($plan['lead_days'] ?? null),
            'follows' => ($plan['follows'] ?? false) === true,
        ];
    }

    /**
     * The numbers of a row: net price wins, else gross minus the discount.
     *
     * @return array{price: int, gross: int|null, discount: string|null, order_qty: int|null, lead_days: int|null, problems: list<string>}
     */
    private function numbers(string $grossText, string $netText, string $orderText, string $leadText, int $discountBasisPoints): array
    {
        $problems = [];
        $gross = $grossText === '' ? null : Money::parseCents($grossText);
        $net = $netText === '' ? null : Money::parseCents($netText);
        if ($gross === false) {
            $problems[] = PurchasingText::get('price_list.bad_gross');
        }
        if ($net === false) {
            $problems[] = PurchasingText::get('price_list.bad_net');
        }
        if ($gross === null && $net === null) {
            $problems[] = PurchasingText::get('price_list.no_price');
        }
        // A price of zero would set the sale price to zero as well (price factor), so it is refused, never applied.
        if ((is_int($gross) && $gross <= 0) || (is_int($net) && $net <= 0)) {
            $problems[] = PurchasingText::get('price_list.zero_price');
        }
        $orderQty = $orderText === '' ? null : (ctype_digit($orderText) && (int) $orderText > 0 && (int) $orderText <= 1_000_000 ? (int) $orderText : false);
        if ($orderQty === false) {
            $problems[] = PurchasingText::get('price_list.bad_order_qty');
        }
        $leadDays = $leadText === '' ? null : (ctype_digit($leadText) && (int) $leadText <= 365 ? (int) $leadText : false);
        if ($leadDays === false) {
            $problems[] = PurchasingText::get('price_list.bad_lead_days');
        }
        if ($problems !== []) {
            return ['price' => 0, 'gross' => null, 'discount' => null, 'order_qty' => null, 'lead_days' => null, 'problems' => $problems];
        }
        if ($net !== null) {
            $discount = $gross !== null && $gross > 0 ? number_format(100 * (1 - $net / $gross), 2, '.', '') : null;

            return ['price' => $net, 'gross' => $gross, 'discount' => $discount, 'order_qty' => $orderQty, 'lead_days' => $leadDays, 'problems' => []];
        }
        $gross ??= 0;
        $price = Money::share($gross, 10000 - $discountBasisPoints, 10000);
        if ($price <= 0) {
            return ['price' => 0, 'gross' => null, 'discount' => null, 'order_qty' => null, 'lead_days' => null, 'problems' => [PurchasingText::get('price_list.zero_price')]];
        }

        return [
            'price' => $price,
            'gross' => $gross,
            'discount' => number_format($discountBasisPoints / 100, 2, '.', ''),
            'order_qty' => $orderQty,
            'lead_days' => $leadDays,
            'problems' => [],
        ];
    }

    private function normalize(string $header): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii($header))) ?? '';
    }

    private function euro(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, ',', '.');
    }
}
