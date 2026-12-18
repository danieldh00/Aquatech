<?php

namespace App\Domains\Purchasing;

use App\Domains\Articles\PurchasePrices;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
 * ADR 0127 adds the rest of the old screen: discount rules per article or category (before the list's discount), an
 * effective date in the future (the prices wait in supplier_price_changes), linking an unknown row to an existing
 * article or adding it as a new one (only on the user's choice, the name only gives suggestions), and archiving
 * articles that vanished from the list (only without another supplier).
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

    /** Suggestions on the name are made for this many unknown rows, each with at most MAX_SUGGESTIONS articles. */
    private const int SUGGESTED_ROWS = 200;

    private const int MAX_SUGGESTIONS = 3;

    public function __construct(private readonly PurchasePrices $articles, private readonly DiscountRules $rules) {}

    /** Today in Europe/Amsterdam as Y-m-d: a list effective today or earlier takes effect at once. */
    public static function today(): string
    {
        return CarbonImmutable::now('Europe/Amsterdam')->toDateString();
    }

    /**
     * Checks a price list without writing anything: per row nieuw, wijzigt, ongewijzigd, onbekend or fout.
     *
     * @param  list<string>  $headers
     * @param  list<array{line: int, cells: list<string|int|float|null>}>  $rows  `line` = row number in the file
     * @param  array<string, string>|null  $mapping  field to header; null = remembered or recognised
     * @return array{mapping: array<string, string>, discount_pct: string, effective_on: string, deferred: bool, results: list<array<string, mixed>>, counts: array<string, int>, vanished: list<array<string, mixed>>}
     */
    public function preview(string $supplierId, ?string $defaultDiscountPct, array $headers, array $rows, ?array $mapping, ?string $discountPct, ?string $effectiveOn = null): array
    {
        $plan = $this->plan($supplierId, $defaultDiscountPct, $headers, $rows, $mapping, $discountPct, $effectiveOn);
        $results = array_map(fn (array $result): array => array_diff_key($result, ['plan' => true, 'remembered' => true]), $plan['results']);

        return [
            'mapping' => $plan['mapping'], 'discount_pct' => $plan['discount_pct'], 'effective_on' => $plan['effective_on'], 'deferred' => $plan['deferred'],
            'results' => $results, 'counts' => $plan['counts'], 'vanished' => $plan['vanished'],
        ];
    }

    /**
     * Applies the selected rows: everything new or changed, except excluded lines and articles changed by hand (those
     * only when their line is in `overwrite`). An unknown row is only written when the user linked it to an article
     * (`links`, line to article id) or chose to add it (`creates`). With an effective date in the future every price
     * waits in supplier_price_changes instead. Vanished articles in `archive` are archived when they have no other
     * supplier. Each row in its own transaction; a refused row is reported, the rest goes on.
     *
     * @param  list<string>  $headers
     * @param  list<array{line: int, cells: list<string|int|float|null>}>  $rows  `line` = row number in the file
     * @param  array<string, string>|null  $mapping
     * @param  array{exclude?: list<int>, overwrite?: list<int>, links?: array<int, string>, creates?: list<int>, archive?: list<string>}  $choices
     * @return array{changed: int, added: int, unchanged: int, skipped: int, scheduled: int, linked: int, created: int, archived: int, effective_on: string, failed: list<array{line: int, message: string}>}
     */
    public function apply(string $supplierId, string $supplierName, ?string $defaultDiscountPct, array $headers, array $rows, ?array $mapping, ?string $discountPct, ?string $effectiveOn, array $choices, string $fileName, ?string $actorId): array
    {
        $plan = $this->plan($supplierId, $defaultDiscountPct, $headers, $rows, $mapping, $discountPct, $effectiveOn);
        $excluded = array_flip($choices['exclude'] ?? []);
        $overwritten = array_flip($choices['overwrite'] ?? []);
        $links = $choices['links'] ?? [];
        $creates = array_flip($choices['creates'] ?? []);
        $deferred = $plan['deferred'];
        $outcome = ['changed' => 0, 'added' => 0, 'unchanged' => 0, 'skipped' => 0, 'scheduled' => 0, 'linked' => 0, 'created' => 0, 'archived' => 0,
            'effective_on' => $plan['effective_on'], 'failed' => []];
        $list = SupplierPriceList::query()->create([
            'supplier_id' => $supplierId, 'file_name' => Str::limit($fileName, 197), 'mapping' => $plan['mapping'],
            'discount_pct' => $discountPct, 'effective_on' => $plan['effective_on'], 'created_by' => $actorId,
        ]);
        $linkedArticles = [];

        foreach ($plan['results'] as $result) {
            $line = is_int($result['line']) ? $result['line'] : 0;
            $values = $this->actionOf($result['plan']);
            if ($result['status'] === 'ongewijzigd') {
                $outcome['unchanged']++;
                // The first list with this price: remember it, so the next list sees hand changes and vanished articles.
                if ($values !== null && $values['article_id'] !== null && ! $deferred && ($result['remembered'] ?? true) === false) {
                    SupplierPrice::query()->create([
                        'article_id' => $values['article_id'], 'supplier_id' => $supplierId, 'price_list_id' => $list->id, 'gross_price_cents' => $values['gross'],
                        'discount_pct' => $values['discount'], 'cost_price_cents' => $values['price'], 'applied_at' => now(),
                    ]);
                }

                continue;
            }
            if ($result['status'] === 'onbekend' && $values !== null && ! isset($excluded[$line]) && (isset($links[$line]) || isset($creates[$line]))) {
                $this->applyUnknown($supplierId, $supplierName, $result, $values, $links[$line] ?? null, $deferred, $plan['effective_on'], $list->id, $actorId, $linkedArticles, $outcome);

                continue;
            }
            if (! in_array($result['status'], ['nieuw', 'wijzigt'], true) || isset($excluded[$line]) || ($result['manual'] && ! isset($overwritten[$line])) || $values === null || $values['article_id'] === null) {
                $outcome['skipped']++;

                continue;
            }
            try {
                DB::transaction(function () use ($supplierId, $values, $list, $actorId, $deferred, $plan): void {
                    $deferred
                        ? $this->schedule($supplierId, $values, $plan['effective_on'], $list->id, $actorId)
                        : $this->commit($supplierId, $values, $list->id, $actorId);
                });
                $outcome[$deferred ? 'scheduled' : ($result['status'] === 'nieuw' ? 'added' : 'changed')]++;
            } catch (\Throwable $error) {
                report($error);
                $outcome['failed'][] = ['line' => $line, 'message' => (is_string($result['code']) ? $result['code'] : '').': niet verwerkt.'];
            }
        }

        $archive = array_flip($choices['archive'] ?? []);
        foreach ($plan['vanished'] as $vanished) {
            if (! isset($archive[$vanished['article_id']])) {
                continue;
            }
            if (! $vanished['can_archive']) {
                $outcome['failed'][] = ['line' => 0, 'message' => PurchasingText::get('price_list.other_supplier', ['code' => $vanished['code']])];

                continue;
            }
            if ($this->articles->archive($vanished['article_id'])) {
                $outcome['archived']++;
            }
        }
        $list->forceFill([
            'changed' => $outcome['changed'] + $outcome['scheduled'], 'added' => $outcome['added'] + $outcome['linked'] + $outcome['created'],
            'skipped' => $outcome['skipped'] + count($outcome['failed']), 'archived' => $outcome['archived'],
        ])->save();

        return $outcome;
    }

    /**
     * Applies the prices that wait for today or earlier (hourly round). A price for an archived article or article group
     * is dropped; a price that fails stays and is tried again next round. Returns the number applied.
     */
    public function applyDueChanges(?string $today = null): int
    {
        $today ??= self::today();
        $applied = 0;
        $changes = SupplierPriceChange::query()->where('effective_on', '<=', $today)->orderBy('effective_on')->orderBy('id')->get();
        if ($changes->isEmpty()) {
            return 0;
        }
        $articles = $this->articles->articles(array_values(array_unique($changes->pluck('article_id')->map(static fn (mixed $id): string => is_string($id) ? $id : '')->all())));
        foreach ($changes as $change) {
            $article = $articles[$change->article_id] ?? null;
            if ($article === null || $article['archived'] || $article['is_group']) {
                $change->delete();

                continue;
            }
            $values = [
                'article_id' => $change->article_id, 'sku' => $change->supplier_sku, 'price' => $change->cost_price_cents, 'gross' => $change->gross_price_cents,
                'discount' => $change->discount_pct, 'order_qty' => null, 'lead_days' => null, 'follows' => false,
            ];
            try {
                DB::transaction(function () use ($change, $values): void {
                    $this->commit($change->supplier_id, $values, $change->price_list_id, $change->created_by, $change->effective_on->toDateString());
                    $change->delete();
                });
                $applied++;
            } catch (\Throwable $error) {
                Log::error('Price change of a price list could not be applied; it is tried again next round.', ['change' => $change->id, 'error' => $error->getMessage()]);
            }
        }

        return $applied;
    }

    /**
     * A price typed on an article (TAK-0065): effective today or earlier it takes effect at once, later it waits in
     * supplier_price_changes like a price from a list with an effective date. The supplier must be linked to the
     * article already. Returns `toegepast` or `ingepland`.
     */
    public function enterPrice(string $articleId, string $supplierId, int $costPriceCents, ?int $grossCents, ?string $discountPct, string $effectiveOn, ?string $actorId): string
    {
        $values = ['article_id' => $articleId, 'sku' => '', 'price' => $costPriceCents, 'gross' => $grossCents, 'discount' => $discountPct, 'order_qty' => null, 'lead_days' => null, 'follows' => false];
        if ($effectiveOn > self::today()) {
            $this->schedule($supplierId, $values, $effectiveOn, null, $actorId);

            return 'ingepland';
        }
        DB::transaction(fn () => $this->commit($supplierId, $values, null, $actorId, $effectiveOn));

        return 'toegepast';
    }

    /**
     * Writes one price: to the supplier link, to the remembered list price and (for the supplier the article follows)
     * to the article. Call inside a transaction.
     *
     * @param  array{article_id: string|null, sku: string, price: int, gross: int|null, discount: string|null, order_qty: int|null, lead_days: int|null, follows: bool}  $values
     */
    private function commit(string $supplierId, array $values, ?string $listId, ?string $actorId, ?string $effectiveOn = null): void
    {
        $articleId = (string) $values['article_id'];
        $source = $listId === null ? SupplierPriceHistory::MANUAL : SupplierPriceHistory::LIST;
        $follows = $this->articles->saveSupplierPrice($articleId, $supplierId, $values['sku'], $values['price'], $values['order_qty'], $values['lead_days']);
        SupplierPrice::query()->updateOrCreate(
            ['article_id' => $articleId, 'supplier_id' => $supplierId],
            ['price_list_id' => $listId, 'gross_price_cents' => $values['gross'], 'discount_pct' => $values['discount'], 'cost_price_cents' => $values['price'], 'applied_at' => now()],
        );
        if ($follows || $values['follows']) {
            $this->articles->recordCostPrice($articleId, $values['price'], $actorId, $source);
        }
        SupplierPriceHistory::query()->create([
            'article_id' => $articleId, 'supplier_id' => $supplierId, 'price_list_id' => $listId, 'source' => $source, 'effective_on' => $effectiveOn ?? self::today(),
            'gross_price_cents' => $values['gross'], 'discount_pct' => $values['discount'], 'cost_price_cents' => $values['price'], 'created_by' => $actorId,
        ]);
        // A price applied now replaces one that was waiting for this article and supplier.
        SupplierPriceChange::query()->where('article_id', $articleId)->where('supplier_id', $supplierId)->delete();
    }

    /**
     * Puts one price aside for its effective date (one per article and supplier: a newer list replaces it).
     *
     * @param  array{article_id: string|null, sku: string, price: int, gross: int|null, discount: string|null, order_qty: int|null, lead_days: int|null, follows: bool}  $values
     */
    private function schedule(string $supplierId, array $values, string $effectiveOn, ?string $listId, ?string $actorId): void
    {
        SupplierPriceChange::query()->updateOrCreate(
            ['article_id' => (string) $values['article_id'], 'supplier_id' => $supplierId],
            ['price_list_id' => $listId, 'effective_on' => $effectiveOn, 'supplier_sku' => $values['sku'], 'gross_price_cents' => $values['gross'],
                'discount_pct' => $values['discount'], 'cost_price_cents' => $values['price'], 'created_by' => $actorId],
        );
    }

    /**
     * An unknown row the user chose for: link it to an existing article (not archived, no group, not yet at this
     * supplier) or add it as a new article with the supplier's article number as code.
     *
     * @param  array<string, mixed>  $result
     * @param  array{article_id: string|null, sku: string, price: int, gross: int|null, discount: string|null, order_qty: int|null, lead_days: int|null, follows: bool}  $values
     * @param  array<string, true>  $linkedArticles  articles linked earlier in this list
     * @param  array{changed: int, added: int, unchanged: int, skipped: int, scheduled: int, linked: int, created: int, archived: int, effective_on: string, failed: list<array{line: int, message: string}>}  $outcome
     */
    private function applyUnknown(string $supplierId, string $supplierName, array $result, array $values, ?string $linkTo, bool $deferred, string $effectiveOn, string $listId, ?string $actorId, array &$linkedArticles, array &$outcome): void
    {
        $line = is_int($result['line']) ? $result['line'] : 0;
        if ($values['sku'] === '') {
            $outcome['failed'][] = ['line' => $line, 'message' => PurchasingText::get('price_list.no_sku')];

            return;
        }
        if ($linkTo !== null) {
            $article = $this->articles->articles([$linkTo])[$linkTo] ?? null;
            if ($article === null || $article['archived'] || $article['is_group']) {
                $outcome['failed'][] = ['line' => $line, 'message' => PurchasingText::get('price_list.link_unusable')];

                return;
            }
            $already = array_filter($this->articles->supplierLinks([$linkTo])[$linkTo] ?? [], static fn (array $link): bool => $link['supplier_id'] === $supplierId);
            if ($already !== [] || isset($linkedArticles[$linkTo])) {
                $outcome['failed'][] = ['line' => $line, 'message' => PurchasingText::get('price_list.already_linked', ['code' => $article['code']])];

                return;
            }
            $linkedArticles[$linkTo] = true;
            $values['article_id'] = $linkTo;
        }
        try {
            DB::transaction(function () use (&$values, $linkTo, $result, $supplierId, $supplierName, $deferred, $effectiveOn, $listId, $actorId): void {
                if ($linkTo === null) {
                    $name = is_string($result['name']) ? $result['name'] : '';
                    $ean = is_string($result['ean'] ?? null) && $result['ean'] !== '' ? $result['ean'] : null;
                    $created = $this->articles->createForPriceList(Str::upper($values['sku']), $name, $ean, $deferred ? null : $values['price'], $actorId,
                        PurchasingText::get('price_list.created_note', ['supplier' => $supplierName]));
                    if (! isset($created['id'])) {
                        throw new PurchasingConflict('article_not_created', $created['error'] ?? 'niet aangemaakt');
                    }
                    $values['article_id'] = $created['id'];
                }
                $deferred ? $this->schedule($supplierId, $values, $effectiveOn, $listId, $actorId) : $this->commit($supplierId, $values, $listId, $actorId);
            });
            $outcome[$linkTo === null ? 'created' : 'linked']++;
        } catch (PurchasingConflict $conflict) {
            $outcome['failed'][] = ['line' => $line, 'message' => Str::upper($values['sku']).': '.$conflict->getMessage()];
        } catch (\Throwable $error) {
            report($error);
            $outcome['failed'][] = ['line' => $line, 'message' => Str::upper($values['sku']).': niet verwerkt.'];
        }
    }

    /**
     * @param  list<string>  $headers
     * @param  list<array{line: int, cells: list<string|int|float|null>}>  $rows  `line` = row number in the file
     * @param  array<string, string>|null  $mapping
     * @return array{mapping: array<string, string>, discount_pct: string, effective_on: string, deferred: bool, results: list<array<string, mixed>>, counts: array<string, int>, vanished: list<array{article_id: string, code: string, name: string, supplier_sku: string, other_suppliers: int, can_archive: bool}>}
     */
    private function plan(string $supplierId, ?string $defaultDiscountPct, array $headers, array $rows, ?array $mapping, ?string $discountPct, ?string $effectiveOn): array
    {
        $today = self::today();
        $effectiveOn ??= $today;
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveOn) !== 1 || $effectiveOn > CarbonImmutable::parse($today)->addYears(2)->toDateString()) {
            throw ValidationException::withMessages(['effective_on' => [PurchasingText::get('price_list.bad_effective_on')]]);
        }
        $deferred = $effectiveOn > $today;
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
        $fallbackSource = $discountPct !== null ? 'lijst' : 'leverancier';
        $rules = $this->rules->basisPoints($supplierId);
        $parents = $rules['categories'] === [] ? [] : $this->articles->categoryParents();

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
                'old_cost_price_cents' => null, 'new_cost_price_cents' => null, 'old_sale_price_cents' => null, 'new_sale_price_cents' => null,
                'discount_pct' => null, 'discount_source' => null, 'suggestions' => [], 'plan' => null];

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

            $rowDiscount = isset($found[0]) ? $this->discountFor($articles[$found[0]], $rules, $parents) : null;
            $rowBasisPoints = $rowDiscount['basis_points'] ?? $discountBasisPoints;
            $numbers = $this->numbers($cell('gross_price'), $cell('cost_price'), $cell('order_qty'), $cell('lead_days'), $rowBasisPoints);
            if ($numbers['problems'] !== []) {
                $results[] = [...$result, 'problems' => $numbers['problems']];

                continue;
            }
            // Only a discount that was applied to a gross price is shown with its source; a net price brings its own.
            $source = $cell('cost_price') === '' && $numbers['gross'] !== null ? ($rowDiscount['source'] ?? $fallbackSource) : null;
            $result = [...$result, 'discount_pct' => $numbers['discount'], 'discount_source' => $source];
            if ($found === []) {
                $results[] = [...$result, 'status' => 'onbekend', 'warnings' => [PurchasingText::get('price_list.unknown')], 'ean' => $ean,
                    'plan' => ['article_id' => null, 'sku' => $sku, 'price' => $numbers['price'], 'gross' => $numbers['gross'], 'discount' => $numbers['discount'],
                        'order_qty' => $numbers['order_qty'], 'lead_days' => $numbers['lead_days'], 'follows' => false]];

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
                'manual' => $manual, 'warnings' => $warnings, 'changes' => $changes, 'remembered' => $last !== null,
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
        $results = $this->withSuggestions($results, $articles, $links, $supplierId, $seen);
        $vanished = $this->vanished($supplierId, $articles, $seen);
        $names = [];
        foreach ($columns as $field => $column) {
            $names[$field] = $headers[$column];
        }

        return [
            'mapping' => $names, 'discount_pct' => number_format($discountBasisPoints / 100, 2, '.', ''), 'effective_on' => $effectiveOn, 'deferred' => $deferred,
            'results' => $results, 'counts' => $counts, 'vanished' => $vanished,
        ];
    }

    /**
     * The discount of one article: a rule for the article, else for its category or the nearest parent category with a
     * rule; null when no rule applies (the list's discount or the supplier's default then counts).
     *
     * @param  array{category_id: string|null, id: string}  $article
     * @param  array{articles: array<string, int>, categories: array<string, int>}  $rules
     * @param  array<string, string|null>  $parents
     * @return array{basis_points: int, source: string}|null
     */
    private function discountFor(array $article, array $rules, array $parents): ?array
    {
        if (isset($rules['articles'][$article['id']])) {
            return ['basis_points' => $rules['articles'][$article['id']], 'source' => 'artikel'];
        }
        $category = $article['category_id'];
        // At most 10 levels up: the category tree is shallow, and a loop in bad data must not hang the import.
        for ($depth = 0; $category !== null && $depth < 10; $depth++) {
            if (isset($rules['categories'][$category])) {
                return ['basis_points' => $rules['categories'][$category], 'source' => 'categorie'];
            }
            $category = $parents[$category] ?? null;
        }

        return null;
    }

    /**
     * Adds up to three suggestions on the name to the first unknown rows: articles with most words in common (Jaccard
     * at least 0.4), not archived, no group, not already at this supplier and not already in this list. Only a choice
     * for the user, never a link.
     *
     * @param  list<array<string, mixed>>  $results
     * @param  array<string, array{id: string, code: string, name: string, is_group: bool, archived: bool}>  $articles
     * @param  array<string, list<array{supplier_id: string}>>  $links
     * @param  array<string, true>  $seen
     * @return list<array<string, mixed>>
     */
    private function withSuggestions(array $results, array $articles, array $links, string $supplierId, array $seen): array
    {
        $index = [];
        $wordsOf = [];
        foreach ($articles as $id => $article) {
            $atSupplier = array_filter($links[$id] ?? [], static fn (array $link): bool => $link['supplier_id'] === $supplierId);
            if ($article['archived'] || $article['is_group'] || isset($seen[$id]) || $atSupplier !== []) {
                continue;
            }
            $wordsOf[$id] = $this->words($article['name']);
            foreach ($wordsOf[$id] as $word => $_) {
                $index[$word][] = $id;
            }
        }
        $done = 0;
        foreach ($results as $position => $result) {
            if ($result['status'] !== 'onbekend' || $done >= self::SUGGESTED_ROWS) {
                continue;
            }
            $done++;
            $words = $this->words(is_string($result['name']) ? $result['name'] : '');
            $shared = [];
            foreach ($words as $word => $_) {
                foreach ($index[$word] ?? [] as $id) {
                    $shared[$id] = ($shared[$id] ?? 0) + 1;
                }
            }
            $scored = [];
            foreach ($shared as $id => $count) {
                $score = $count / (count($words) + count($wordsOf[$id]) - $count);
                if ($score >= 0.4) {
                    $scored[] = ['id' => (string) $id, 'score' => $score];
                }
            }
            usort($scored, static fn (array $left, array $right): int => $right['score'] <=> $left['score'] ?: strcmp($left['id'], $right['id']));
            $results[$position]['suggestions'] = array_map(
                static fn (array $hit): array => ['article_id' => $hit['id'], 'code' => $articles[$hit['id']]['code'], 'name' => $articles[$hit['id']]['name']],
                array_slice($scored, 0, self::MAX_SUGGESTIONS),
            );
        }

        return $results;
    }

    /**
     * The words of a name to compare: lower case, letters and digits, at least two characters.
     *
     * @return array<string, true>
     */
    private function words(string $text): array
    {
        $words = [];
        foreach (preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($text))) ?: [] as $word) {
            if (strlen($word) >= 2) {
                $words[$word] = true;
            }
        }

        return $words;
    }

    /**
     * Articles that an earlier price list of this supplier priced, but that are not in this list (and not archived, no
     * group). Archiving is only offered when the article has no other supplier.
     *
     * @param  array<string, array{id: string, code: string, name: string, is_group: bool, archived: bool}>  $articles
     * @param  array<string, true>  $seen
     * @return list<array{article_id: string, code: string, name: string, supplier_sku: string, other_suppliers: int, can_archive: bool}>
     */
    private function vanished(string $supplierId, array $articles, array $seen): array
    {
        $ids = [];
        foreach (SupplierPrice::query()->select(['article_id'])->where('supplier_id', $supplierId)->pluck('article_id') as $articleId) {
            $id = is_string($articleId) ? $articleId : '';
            $article = $articles[$id] ?? null;
            if ($article !== null && ! isset($seen[$id]) && ! $article['archived'] && ! $article['is_group']) {
                $ids[] = $id;
            }
        }
        if ($ids === []) {
            return [];
        }
        $counts = $this->articles->supplierCounts($ids);
        $links = $this->articles->supplierLinks($ids);
        $vanished = [];
        foreach ($ids as $id) {
            $sku = '';
            foreach ($links[$id] ?? [] as $link) {
                if ($link['supplier_id'] === $supplierId) {
                    $sku = $link['supplier_sku'];
                }
            }
            $others = max(0, ($counts[$id] ?? 0) - 1);
            $vanished[] = ['article_id' => $id, 'code' => $articles[$id]['code'], 'name' => $articles[$id]['name'], 'supplier_sku' => $sku, 'other_suppliers' => $others, 'can_archive' => $others === 0];
        }
        usort($vanished, static fn (array $left, array $right): int => strcmp($left['code'], $right['code']));

        return $vanished;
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
     * @return array{article_id: string|null, sku: string, price: int, gross: int|null, discount: string|null, order_qty: int|null, lead_days: int|null, follows: bool}|null
     */
    private function actionOf(mixed $plan): ?array
    {
        if (! is_array($plan)) {
            return null;
        }
        $articleId = $plan['article_id'] ?? null;
        $price = $plan['price'] ?? null;
        if (($articleId !== null && ! is_string($articleId)) || ! is_int($price)) {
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
