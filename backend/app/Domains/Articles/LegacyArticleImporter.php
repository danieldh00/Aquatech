<?php

namespace App\Domains\Articles;

use App\Domains\Articles\Http\ArticleFields;
use App\Domains\Suppliers\Supplier;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Copies the catalogue of the old app (PostgreSQL schema of the old hub) into this database: units, categories,
 * brands, kinds, suppliers, articles (groups first), old numbers, supplier links and packagings. Ids stay the same, so
 * later imports of quotes, orders and purchase orders find their article again. Old prices are euros with decimals
 * and become whole cents; old `archived` flags become a moment.
 *
 * Pictures and PDFs are not copied: the old app stored them encrypted with its own master key, so they cannot be read
 * here. They are uploaded again on the article screen (ADR 0042).
 *
 * Safe to run again: a row that is already here (same id) is left alone, so work done in the new app is never
 * overwritten. A row that would break a rule here (a double code, EAN or number) is left out and counted.
 */
final class LegacyArticleImporter
{
    /**
     * @param  string  $schema  schema of the old hub (a plain identifier)
     * @return array<string, int> counts of what happened, for the report
     */
    public function run(ConnectionInterface $legacy, string $schema, bool $dryRun = false): array
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $schema) !== 1) {
            throw new \InvalidArgumentException('The schema name is not a plain identifier.');
        }

        $counts = [
            'units' => 0, 'categories' => 0, 'categories_dropped' => 0, 'brands' => 0, 'kinds' => 0, 'suppliers' => 0,
            'articles' => 0, 'articles_existing' => 0, 'articles_dropped' => 0, 'ean_dropped' => 0,
            'aliases' => 0, 'aliases_dropped' => 0, 'supplier_links' => 0, 'supplier_links_dropped' => 0,
            'packagings' => 0, 'packagings_dropped' => 0, 'images_skipped' => 0, 'documents_skipped' => 0,
        ];

        DB::beginTransaction();
        try {
            $tenant = $this->mainTenant($legacy, $schema);
            $this->importUnits($legacy, $schema, $tenant, $counts);
            $categories = $this->importCategories($legacy, $schema, $tenant, $counts);
            $this->importBrandsAndKinds($legacy, $schema, $tenant, $counts);
            $this->importSuppliers($legacy, $schema, $tenant, $counts);
            $this->importArticles($legacy, $schema, $tenant, $categories, $counts);
            $this->importAliases($legacy, $schema, $tenant, $counts);
            $this->importSupplierLinks($legacy, $schema, $tenant, $counts);
            $this->importPackagings($legacy, $schema, $tenant, $counts);
            $counts['images_skipped'] = (int) $legacy->table($schema.'.item_images')->where('tenant_id', $tenant)->count();
            $counts['documents_skipped'] = (int) $legacy->table($schema.'.item_documents')->where('tenant_id', $tenant)->count();
            $dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * Only the packagings, for a repeat after the first import dropped some (TAK-0089: codes cut to 10 characters). Articles
     * that were deleted on purpose do not come back; a packaging of a missing article is dropped again.
     *
     * @param  string  $schema  schema of the old hub (a plain identifier)
     * @return array<string, int>
     */
    public function runPackagings(ConnectionInterface $legacy, string $schema): array
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $schema) !== 1) {
            throw new \InvalidArgumentException('The schema name is not a plain identifier.');
        }
        $counts = ['packagings' => 0, 'packagings_dropped' => 0];
        DB::beginTransaction();
        try {
            $this->importPackagings($legacy, $schema, $this->mainTenant($legacy, $schema), $counts);
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }

        return $counts;
    }

    /**
     * Only the units, for a repeat after the first import took only the units that articles used (TAK-0098): the own
     * units of the old app that no article used yet come along now. Never removes or renames a unit.
     *
     * @param  string  $schema  schema of the old hub (a plain identifier)
     * @return array<string, int>
     */
    public function runUnits(ConnectionInterface $legacy, string $schema): array
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $schema) !== 1) {
            throw new \InvalidArgumentException('The schema name is not a plain identifier.');
        }
        $counts = ['units' => 0];
        DB::transaction(function () use ($legacy, $schema, &$counts): void {
            $this->importUnits($legacy, $schema, $this->mainTenant($legacy, $schema), $counts);
        });

        return $counts;
    }

    /** The main organisation of the old app: the oldest live organisation that has no parent. */
    private function mainTenant(ConnectionInterface $legacy, string $schema): string
    {
        $id = $legacy->table($schema.'.tenants')->whereNull('parent_id')->where('environment', 'live')->orderBy('created_at')->value('id');
        if (! is_string($id)) {
            throw new \RuntimeException('No main organisation found in the old database.');
        }

        return $id;
    }

    /**
     * Units are plain names on the old articles; every name in use becomes a unit.
     *
     * @param  array<string, int>  $counts
     */
    private function importUnits(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): void
    {
        $known = [];
        foreach (Unit::query()->pluck('name') as $name) {
            $known[Str::lower($this->str($name))] = true;
        }
        $names = $legacy->table($schema.'.stock_items')->where('tenant_id', $tenant)->distinct()->pluck('unit')->all();
        // The own units of the old app (Artikelen > Eenheden), also those no article uses yet (TAK-0098).
        $ownUnits = $legacy->table('information_schema.tables')->where('table_schema', $schema)->where('table_name', 'stock_units')->exists();
        if ($ownUnits) {
            $names = [...$names, ...$legacy->table($schema.'.stock_units')->where('tenant_id', $tenant)->orderBy('created_at')->pluck('name')->all()];
        }
        foreach ($names as $unit) {
            $name = $this->text($unit, 20);
            if ($name !== null && ! isset($known[Str::lower($name)])) {
                Unit::query()->create(['name' => $name]);
                $known[Str::lower($name)] = true;
                $counts['units']++;
            }
        }
        if (! isset($known['st'])) {
            Unit::query()->create(['name' => 'st']);
        }
    }

    /**
     * Categories keep their id; the level follows from the place in the tree (three levels at most).
     *
     * @param  array<string, int>  $counts
     * @return array<string, true> ids of the categories that exist here after the import
     */
    private function importCategories(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): array
    {
        /** @var array<string, true> $present */
        $present = Category::query()->pluck('id')->flip()->map(static fn (): bool => true)->all();
        $rows = [];
        foreach ($legacy->table($schema.'.item_categories')->where('tenant_id', $tenant)->orderBy('sort')->orderBy('created_at')->get(['id', 'parent_id', 'name', 'sort', 'archived', 'created_at']) as $row) {
            $rows[$this->str($row->id)] = $row;
        }
        $levelOf = function (string $id) use ($rows): int {
            $level = 1;
            for ($step = $rows[$id] ?? null; $step !== null && $step->parent_id !== null && $level <= Category::MAX_LEVEL; $step = $rows[$this->str($step->parent_id)] ?? null) {
                $level++;
            }

            return $level;
        };
        $byLevel = [];
        foreach (array_keys($rows) as $id) {
            $byLevel[$levelOf($id)][] = $id;
        }
        ksort($byLevel);
        foreach ($byLevel as $level => $ids) {
            foreach ($ids as $id) {
                $row = $rows[$id];
                $parent = $row->parent_id === null ? null : $this->str($row->parent_id);
                if ($level > Category::MAX_LEVEL || ($parent !== null && ! isset($present[$parent]))) {
                    $counts['categories_dropped']++;

                    continue;
                }
                if (isset($present[$id])) {
                    continue;
                }
                $category = new Category;
                $category->forceFill([
                    'id' => $id, 'parent_id' => $parent, 'level' => $level, 'name' => mb_substr($this->text($row->name, 120) ?? 'Naamloos', 0, 120),
                    'sort' => $this->whole($row->sort), 'archived_at' => $this->flag($row->archived) ? $this->moment($row->created_at) ?? now() : null,
                    'created_at' => $this->moment($row->created_at),
                ])->save();
                $present[$id] = true;
                $counts['categories']++;
            }
        }

        return $present;
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function importBrandsAndKinds(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): void
    {
        $brands = Brand::query()->pluck('id')->flip()->all();
        $codes = Brand::query()->pluck('code')->flip()->all();
        foreach ($legacy->table($schema.'.main_groups')->where('tenant_id', $tenant)->orderBy('sort')->get(['id', 'code', 'name', 'sort', 'archived', 'created_at']) as $row) {
            $id = $this->str($row->id);
            $code = mb_substr($this->str($row->code), 0, 8);
            if (isset($brands[$id]) || $code === '' || isset($codes[$code])) {
                continue;
            }
            $brand = new Brand;
            $brand->forceFill([
                'id' => $id, 'code' => $code, 'name' => mb_substr($this->text($row->name, 80) ?? $code, 0, 80), 'sort' => $this->whole($row->sort),
                'archived_at' => $this->flag($row->archived) ? $this->moment($row->created_at) ?? now() : null, 'created_at' => $this->moment($row->created_at),
            ])->save();
            $brands[$id] = true;
            $codes[$code] = true;
            $counts['brands']++;
        }

        $kinds = Kind::query()->pluck('id')->flip()->all();
        foreach ($legacy->table($schema.'.sub_groups')->where('tenant_id', $tenant)->orderBy('sort')->get(['id', 'main_group_id', 'code', 'name', 'sort', 'archived', 'created_at']) as $row) {
            $id = $this->str($row->id);
            $brandId = $row->main_group_id === null ? null : $this->str($row->main_group_id);
            if (isset($kinds[$id]) || ($brandId !== null && ! isset($brands[$brandId]))) {
                continue;
            }
            $kind = new Kind;
            $kind->forceFill([
                'id' => $id, 'main_group_id' => $brandId, 'code' => mb_substr($this->str($row->code), 0, 8), 'name' => mb_substr($this->text($row->name, 80) ?? $this->str($row->code), 0, 80),
                'sort' => $this->whole($row->sort), 'archived_at' => $this->flag($row->archived) ? $this->moment($row->created_at) ?? now() : null,
                'created_at' => $this->moment($row->created_at),
            ])->save();
            $kinds[$id] = true;
            $counts['kinds']++;
        }
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function importSuppliers(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): void
    {
        $present = Supplier::query()->pluck('id')->flip()->all();
        $names = Supplier::query()->pluck('name')->mapWithKeys(fn ($name): array => [Str::lower($this->str($name)) => true])->all();
        $rows = $legacy->table($schema.'.suppliers')->where('tenant_id', $tenant)->orderBy('created_at')
            ->get(['id', 'name', 'code', 'contact_name', 'email', 'order_email', 'phone', 'website', 'address', 'postal_code', 'city', 'country', 'language', 'customer_no', 'vat_no', 'chamber_no', 'iban', 'payment_days', 'min_order_amount', 'franco_amount', 'default_discount_pct', 'notes', 'archived', 'created_at',
                'pickup_address', 'bank', 'bic', 'creditor_no', 'currency', 'prepayment', 'deposit_pct', 'production_days', 'transport_days', 'incoterm', 'discount_note']);
        foreach ($rows as $row) {
            $id = $this->str($row->id);
            $name = mb_substr($this->text($row->name, 120) ?? '', 0, 120);
            if (isset($present[$id]) || $name === '' || isset($names[Str::lower($name)])) {
                continue;
            }
            $supplier = new Supplier;
            $supplier->forceFill([
                'id' => $id, 'name' => $name, 'code' => $this->text($row->code, 20) ?? '', 'contact_name' => $this->text($row->contact_name, 120) ?? '',
                'email' => $this->text($row->email, 160) ?? '', 'order_email' => $this->text($row->order_email, 160) ?? '', 'phone' => $this->text($row->phone, 40) ?? '',
                'website' => $this->text($row->website, 200) ?? '', 'address' => $this->text($row->address, 200) ?? '', 'postal_code' => $this->text($row->postal_code, 12) ?? '',
                'city' => $this->text($row->city, 80) ?? '', 'country' => $this->text($row->country, 60) ?? 'Nederland',
                'language' => in_array($row->language ?? null, ['en', 'de'], true) ? $row->language : null, 'customer_no' => $this->text($row->customer_no, 40) ?? '',
                'vat_no' => $this->text($row->vat_no, 20) ?? '', 'chamber_no' => $this->text($row->chamber_no, 20) ?? '', 'iban' => $this->text($row->iban, 34) ?? '',
                'payment_days' => $row->payment_days === null ? null : max(0, $this->whole($row->payment_days)),
                'min_order_amount_cents' => $this->cents($row->min_order_amount), 'franco_amount_cents' => $this->cents($row->franco_amount),
                'default_discount_pct' => $row->default_discount_pct === null ? null : max(0, min(100, round($this->decimal($row->default_discount_pct), 2))),
                'pickup_address' => $this->text($row->pickup_address, 300) ?? '', 'bank' => $this->text($row->bank, 100) ?? '', 'bic' => $this->text($row->bic, 20) ?? '',
                'creditor_no' => $this->text($row->creditor_no, 40) ?? '', 'currency' => strtoupper(substr($this->text($row->currency, 3) ?? '', 0, 3)) ?: 'EUR',
                'prepayment' => $this->flag($row->prepayment), 'deposit_pct' => $row->deposit_pct === null ? null : max(0, min(100, round($this->decimal($row->deposit_pct), 2))),
                'production_days' => $row->production_days === null ? null : max(0, min(365, $this->whole($row->production_days))),
                'transport_days' => $row->transport_days === null ? null : max(0, min(365, $this->whole($row->transport_days))),
                'incoterm' => in_array($row->incoterm ?? null, Supplier::INCOTERMS, true) ? $row->incoterm : '', 'discount_note' => $this->text($row->discount_note, 500) ?? '',
                'notes' => $this->text($row->notes, 5000) ?? '', 'archived_at' => $this->flag($row->archived) ? $this->moment($row->created_at) ?? now() : null,
                'created_at' => $this->moment($row->created_at),
            ])->save();
            $present[$id] = true;
            $names[Str::lower($name)] = true;
            $counts['suppliers']++;
        }
    }

    /**
     * Article groups first, then everything else (a sub-article points at its group).
     *
     * @param  array<string, true>  $categories
     * @param  array<string, int>  $counts
     */
    private function importArticles(ConnectionInterface $legacy, string $schema, string $tenant, array $categories, array &$counts): void
    {
        $present = Article::query()->pluck('id')->flip()->all();
        $codes = Article::query()->pluck('code')->mapWithKeys(fn ($code): array => [Str::lower($this->str($code)) => true])->all();
        $eans = Article::query()->whereNotNull('ean')->pluck('ean')->flip()->all();
        $brands = Brand::query()->pluck('id')->flip()->all();
        $kinds = Kind::query()->pluck('id')->flip()->all();
        $units = [];
        foreach (Unit::query()->pluck('name') as $name) {
            $units[Str::lower($this->str($name))] = $this->str($name);
        }

        $query = $legacy->table($schema.'.stock_items')->where('tenant_id', $tenant)
            ->select(['id', 'code', 'name', 'unit', 'ean', 'description', 'notes', 'category_id', 'main_group_id', 'sub_group_id', 'is_group', 'group_id', 'attributes', 'sub_values',
                'vat_rate', 'revenue_group', 'cost_price', 'transport_cost', 'sale_price', 'business_price', 'price_mode', 'price_factor', 'weight_grams', 'unit_content', 'stock_managed',
                'specifications', 'supplier_delivers', 'delivery_rules', 'lead_days_min', 'lead_days_max', 'archived', 'created_at', 'updated_at'])
            ->orderByRaw('(group_id IS NOT NULL)')->orderBy('created_at')->orderBy('id');

        foreach ($query->cursor() as $row) {
            $id = $this->str($row->id);
            if (isset($present[$id])) {
                $counts['articles_existing']++;

                continue;
            }
            $code = $this->text($row->code, 40) ?? '';
            $groupId = $row->group_id === null ? null : $this->str($row->group_id);
            if ($code === '' || isset($codes[Str::lower($code)]) || ($groupId !== null && ! isset($present[$groupId]))) {
                $counts['articles_dropped']++;

                continue;
            }
            $ean = $this->text($row->ean, 14);
            $ean = $ean === null ? null : Ean::clean($ean);
            if ($ean !== null && isset($eans[$ean])) {
                $ean = null;
                $counts['ean_dropped']++;
            }
            $categoryId = $row->category_id === null ? null : $this->str($row->category_id);
            $unit = $this->text($row->unit, 20) ?? 'st';
            $isGroup = $this->flag($row->is_group);
            $revenue = $this->text($row->revenue_group, 40) ?? 'producten';
            $mode = $this->str($row->price_mode) === Article::PRICE_FACTOR ? Article::PRICE_FACTOR : Article::PRICE_FIXED;

            $article = new Article;
            $article->forceFill([
                'id' => $id, 'code' => $code, 'name' => mb_substr($this->text($row->name, 200) ?? $code, 0, 200), 'unit' => $units[Str::lower($unit)] ?? $unit,
                'ean' => $ean, 'description' => $this->text($row->description, 20000) ?? '', 'notes' => $this->text($row->notes, 2000) ?? '',
                'category_id' => $categoryId !== null && isset($categories[$categoryId]) ? $categoryId : null,
                'main_group_id' => $row->main_group_id !== null && isset($brands[$this->str($row->main_group_id)]) ? $this->str($row->main_group_id) : null,
                'sub_group_id' => $row->sub_group_id !== null && isset($kinds[$this->str($row->sub_group_id)]) ? $this->str($row->sub_group_id) : null,
                'is_group' => $isGroup, 'group_id' => $groupId, 'options' => $isGroup ? $this->options($row->attributes) : [], 'sub_values' => $groupId === null ? [] : $this->subValues($row->sub_values),
                'vat_rate' => in_array($this->whole($row->vat_rate), Article::VAT_RATES, true) ? $this->whole($row->vat_rate) : 21, 'revenue_group' => $revenue,
                'cost_price_cents' => $isGroup ? null : $this->cents($row->cost_price), 'sale_price_cents' => $isGroup ? null : $this->cents($row->sale_price),
                'business_price_cents' => $isGroup ? null : $this->cents($row->business_price), 'price_mode' => $mode,
                'transport_cost_cents' => $isGroup ? null : $this->cents($row->transport_cost),
                // Delivered by the supplier to the customer (Melding: TAK-0022, ADR 0128).
                'supplier_delivers' => ! $isGroup && $this->flag($row->supplier_delivers),
                'price_factor' => $row->price_factor === null ? null : max(PriceRounding::MIN_FACTOR, min(PriceRounding::MAX_FACTOR, round($this->decimal($row->price_factor), 4))),
                'weight_grams' => $row->weight_grams === null ? null : max(0, $this->whole($row->weight_grams)),
                'unit_content' => $row->unit_content === null || $this->decimal($row->unit_content) <= 0 ? null : round($this->decimal($row->unit_content), 4),
                'stock_managed' => $row->stock_managed === null ? true : $this->flag($row->stock_managed), 'specifications' => $this->specifications($row->specifications),
                // Delivery terms of the shop (ADR 0093): rules with minQty/maxQty become min_qty/max_qty; a lead time only as a pair.
                'delivery_rules' => DeliveryRules::clean($row->delivery_rules), ...$this->leadDays($row->lead_days_min, $row->lead_days_max),
                'archived_at' => $this->flag($row->archived) ? $this->moment($row->updated_at) ?? now() : null,
                'created_at' => $this->moment($row->created_at), 'updated_at' => $this->moment($row->updated_at),
            ])->save();
            $present[$id] = true;
            $codes[Str::lower($code)] = true;
            if ($ean !== null) {
                $eans[$ean] = true;
            }
            $counts['articles']++;
        }
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function importAliases(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): void
    {
        $taken = Article::query()->pluck('code')->mapWithKeys(fn ($code): array => [Str::lower($this->str($code)) => true])->all();
        foreach (ArticleAlias::query()->pluck('alias') as $alias) {
            $taken[Str::lower($this->str($alias))] = true;
        }
        $articles = Article::query()->pluck('id')->flip()->all();
        $perArticle = ArticleAlias::query()->selectRaw('article_id, count(*) as total')->groupBy('article_id')->pluck('total', 'article_id')->all();

        foreach ($legacy->table($schema.'.item_aliases')->where('tenant_id', $tenant)->orderBy('created_at')->get(['item_id', 'alias', 'kind', 'created_at']) as $row) {
            $articleId = $this->str($row->item_id);
            $alias = $this->text($row->alias, 40);
            if ($alias === null || ! isset($articles[$articleId]) || isset($taken[Str::lower($alias)]) || ($perArticle[$articleId] ?? 0) >= 50) {
                $counts['aliases_dropped']++;

                continue;
            }
            $record = new ArticleAlias;
            $record->forceFill(['article_id' => $articleId, 'alias' => $alias, 'kind' => 'oud', 'created_at' => $this->moment($row->created_at)])->save();
            $taken[Str::lower($alias)] = true;
            $perArticle[$articleId] = (is_int($perArticle[$articleId] ?? null) ? $perArticle[$articleId] : 0) + 1;
            $counts['aliases']++;
        }
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function importSupplierLinks(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): void
    {
        $articles = Article::query()->where('is_group', false)->pluck('id')->flip()->all();
        $suppliers = Supplier::query()->pluck('id')->flip()->all();
        $seen = [];
        $preferred = [];
        foreach (ArticleSupplier::query()->get(['article_id', 'supplier_id', 'preferred']) as $link) {
            $seen[$link->article_id.'|'.$link->supplier_id] = true;
            if ($link->preferred) {
                $preferred[$link->article_id] = true;
            }
        }

        // The lower bound of the lead time exists only in databases of version 1.76.9 and later.
        $hasLeadMin = $legacy->selectOne('select 1 as found from information_schema.columns where table_schema = ? and table_name = ? and column_name = ?', [$schema, 'item_suppliers', 'lead_days_min']) !== null;
        foreach ($legacy->table($schema.'.item_suppliers')->where('tenant_id', $tenant)->orderBy('rank')->orderBy('created_at')
            ->get(['item_id', 'supplier_id', 'supplier_sku', 'cost_price', 'order_qty', 'lead_days', ...($hasLeadMin ? ['lead_days_min'] : []), 'preferred', 'created_at']) as $row) {
            $articleId = $this->str($row->item_id);
            $supplierId = $this->str($row->supplier_id);
            $key = $articleId.'|'.$supplierId;
            if (! isset($articles[$articleId]) || ! isset($suppliers[$supplierId]) || isset($seen[$key])) {
                $counts['supplier_links_dropped']++;

                continue;
            }
            $wantsPreferred = $this->flag($row->preferred) && ! isset($preferred[$articleId]);
            $link = new ArticleSupplier;
            $link->forceFill([
                'article_id' => $articleId, 'supplier_id' => $supplierId, 'supplier_sku' => $this->text($row->supplier_sku, 60) ?? '',
                'cost_price_cents' => $this->cents($row->cost_price), 'order_qty' => max(1, $this->whole($row->order_qty)),
                'lead_days' => $row->lead_days === null ? null : max(0, $this->whole($row->lead_days)), 'preferred' => $wantsPreferred,
                'lead_days_min' => $row->lead_days === null ? null : max(0, min($this->whole($row->lead_days), $this->whole($row->lead_days_min ?? $row->lead_days))),
                'created_at' => $this->moment($row->created_at),
            ])->save();
            $seen[$key] = true;
            if ($wantsPreferred) {
                $preferred[$articleId] = true;
            }
            $counts['supplier_links']++;
        }
    }

    /**
     * A packaging of packagings points at its parent: those with a parent come after it.
     *
     * @param  array<string, int>  $counts
     */
    private function importPackagings(ConnectionInterface $legacy, string $schema, string $tenant, array &$counts): void
    {
        $articles = Article::query()->where('is_group', false)->pluck('id')->flip()->all();
        $present = ArticlePackaging::query()->pluck('id')->flip()->all();
        $used = [];
        foreach (ArticlePackaging::query()->get(['article_id', 'code']) as $packaging) {
            $used[$packaging->article_id.'|'.Str::lower($packaging->code)] = true;
        }
        $eans = ArticlePackaging::query()->whereNotNull('ean')->pluck('ean')->flip()->all();
        foreach (Article::query()->whereNotNull('ean')->pluck('ean') as $ean) {
            $eans[$this->str($ean)] = true;
        }

        $rows = $legacy->table($schema.'.item_packagings')->where('tenant_id', $tenant)->orderBy('factor')->orderBy('created_at')
            ->get(['id', 'item_id', 'code', 'name', 'factor', 'sale_price', 'business_price', 'ean', 'audience', 'active', 'parent_id', 'parent_qty', 'created_at']);
        $sort = 0;
        $pending = $rows->all();
        for ($round = 0; $round < 4 && $pending !== []; $round++) {
            $next = [];
            foreach ($pending as $row) {
                $id = $this->str($row->id);
                $parent = $row->parent_id === null ? null : $this->str($row->parent_id);
                if ($parent !== null && ! isset($present[$parent])) {
                    $next[] = $row;

                    continue;
                }
                $articleId = $this->str($row->item_id);
                $code = $this->text($row->code, 40) ?? '';
                if (isset($present[$id])) {
                    continue;
                }
                if (! isset($articles[$articleId]) || $code === '' || isset($used[$articleId.'|'.Str::lower($code)]) || $this->whole($row->factor) < 2) {
                    $counts['packagings_dropped']++;

                    continue;
                }
                $ean = $this->text($row->ean, 14);
                $ean = $ean === null ? null : Ean::clean($ean);
                if ($ean !== null && isset($eans[$ean])) {
                    $ean = null;
                }
                $packaging = new ArticlePackaging;
                $packaging->forceFill([
                    'id' => $id, 'article_id' => $articleId, 'code' => $code, 'name' => mb_substr($this->text($row->name, 60) ?? $code, 0, 60), 'parent_id' => $parent,
                    'parent_qty' => $parent === null || $row->parent_qty === null ? null : max(1, $this->whole($row->parent_qty)), 'factor' => $this->whole($row->factor),
                    'sale_price_cents' => $this->cents($row->sale_price), 'business_price_cents' => $this->cents($row->business_price), 'ean' => $ean,
                    'audience' => in_array($this->str($row->audience), ['iedereen', 'zakelijk', 'groothandel'], true) ? $this->str($row->audience) : 'iedereen',
                    'active' => $row->active === null ? true : $this->flag($row->active), 'sort' => $sort++, 'created_at' => $this->moment($row->created_at),
                ])->save();
                $present[$id] = true;
                $used[$articleId.'|'.Str::lower($code)] = true;
                if ($ean !== null) {
                    $eans[$ean] = true;
                }
                $counts['packagings']++;
            }
            $pending = $next;
        }
        $counts['packagings_dropped'] += count($pending);
    }

    /**
     * The options of an article group as the old app stored them (JSON text): `[{name, values}]`.
     *
     * @return list<array{name: string, values: list<string>}>
     */
    private function options(mixed $json): array
    {
        $out = [];
        foreach ($this->decoded($json) as $option) {
            if (! is_array($option) || ! is_string($option['name'] ?? null) || ! is_array($option['values'] ?? null)) {
                continue;
            }
            $values = array_values(array_filter(array_map(static fn (mixed $value): string => is_scalar($value) ? mb_substr(trim((string) $value), 0, ArticleFields::VALUE_MAX) : '', $option['values']), static fn (string $value): bool => $value !== ''));
            if ($values !== [] && trim($option['name']) !== '') {
                $out[] = ['name' => mb_substr(trim($option['name']), 0, 40), 'values' => array_slice($values, 0, 60)];
            }
        }

        return array_slice($out, 0, 5);
    }

    /**
     * @return array<string, string>
     */
    private function subValues(mixed $json): array
    {
        $out = [];
        foreach ($this->decoded($json) as $name => $value) {
            if (is_string($name) && is_scalar($value)) {
                $out[$name] = (string) $value;
            }
        }

        return $out;
    }

    /**
     * @return list<array{name: string, value: string}>
     */
    private function specifications(mixed $json): array
    {
        $out = [];
        foreach ($this->decoded($json) as $row) {
            if (is_array($row) && is_string($row['name'] ?? null) && is_scalar($row['value'] ?? null) && trim($row['name']) !== '' && trim((string) $row['value']) !== '') {
                $out[] = ['name' => mb_substr(trim($row['name']), 0, 60), 'value' => mb_substr(trim((string) $row['value']), 0, 200)];
            }
        }

        return array_slice($out, 0, 50);
    }

    /**
     * @return array<mixed>
     */
    private function decoded(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }
        if (! is_string($json) || $json === '') {
            return [];
        }
        $value = json_decode($json, true);

        return is_array($value) ? $value : [];
    }

    /** Euros with decimals (as the old app stored them) as whole cents, without float surprises: 0.1 + 0.2 stays 30. */
    private function cents(mixed $value): ?int
    {
        if (! is_numeric($value) || (float) $value < 0) {
            return null;
        }

        return min(100_000_000_00, (int) round((float) $value * 100));
    }

    /**
     * The own lead time of an article: both or neither, between 0 and 365 days and the maximum not below the minimum.
     *
     * @return array{lead_days_min: int|null, lead_days_max: int|null}
     */
    private function leadDays(mixed $min, mixed $max): array
    {
        if (! is_numeric($min) || ! is_numeric($max)) {
            return ['lead_days_min' => null, 'lead_days_max' => null];
        }
        $low = max(0, min(DeliveryRules::MAX_LEAD_DAYS, (int) $min));
        $high = max($low, min(DeliveryRules::MAX_LEAD_DAYS, (int) $max));

        return ['lead_days_min' => $low, 'lead_days_max' => $high];
    }

    /** Trimmed text cut to the column length; empty becomes null. */
    private function text(mixed $value, int $length): ?string
    {
        $text = trim(mb_substr(str_replace("\r", '', is_scalar($value) ? (string) $value : ''), 0, $length));

        return $text === '' ? null : $text;
    }

    private function moment(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value) : null;
    }

    private function flag(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 't' || $value === 'true';
    }

    private function str(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private function whole(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private function decimal(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
