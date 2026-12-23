<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Brand;
use App\Domains\Articles\Category;
use App\Domains\Articles\Kind;
use App\Domains\Suppliers\Supplier;
use App\Domains\Team\SensitiveData;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;

/**
 * All articles as one Excel sheet, with the same columns as the import (so a file can be changed and read back in)
 * and a few columns that only inform. Money is shown in euros; the amounts in the database stay in cents.
 */
final class ArticleExport
{
    private const array SELECT = [
        'id', 'code', 'name', 'unit', 'ean', 'category_id', 'vat_rate', 'revenue_group', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents',
        'business_price_cents', 'price_mode', 'price_factor', 'weight_grams', 'unit_content', 'stock_managed', 'description', 'notes',
        'main_group_id', 'sub_group_id', 'is_group', 'group_id', 'archived_at', 'shipping_class_id', 'shipping_class_auto',
    ];

    public function __construct(private readonly XlsxWriter $writer) {}

    public function build(?User $viewer = null): string
    {
        $paths = $this->categoryPaths();
        $aliases = $this->aliases();
        $suppliers = $this->preferredSuppliers();
        $keywords = ShopArticleTerms::query()->whereNotNull('keywords')->pluck('keywords', 'article_id')->all();
        $classes = [];
        foreach (ShippingClass::query()->get(['id', 'name']) as $class) {
            $classes[$class->id] = $class->name;
        }
        $brands = Brand::query()->pluck('name', 'id')->all();
        $kinds = Kind::query()->pluck('name', 'id')->all();
        $groups = Article::query()->where('is_group', true)->pluck('code', 'id')->all();

        $header = [...array_map(static fn (TransferField $field): string => $field->label, ArticleImport::fields()), ...ArticleImport::INFO_HEADINGS];
        // A group has no value for these columns and the import refuses a filled one, so a group row leaves them empty (TAK-0131).
        $groupBlank = [];
        foreach (ArticleImport::fields() as $index => $field) {
            if (in_array($field->key, ArticleImport::NOT_FOR_GROUP, true)) {
                $groupBlank[] = $index;
            }
        }
        /** @var list<list<bool|float|int|string|null>> $rows */
        $rows = [];
        foreach (Article::query()->select(self::SELECT)->orderBy('code')->orderBy('id')->lazy(500) as $article) {
            $supplier = $suppliers[$article->id] ?? ['name' => '', 'sku' => ''];
            $row = [
                $article->code, $article->name, $article->unit, $article->ean ?? '', $paths[$article->category_id ?? ''] ?? '',
                $article->vat_rate, $article->revenue_group, self::euros($article->cost_price_cents), self::euros($article->transport_cost_cents),
                self::euros($article->sale_price_cents),
                self::euros($article->business_price_cents), $article->price_mode, self::decimal($article->price_factor), $article->weight_grams,
                self::decimal($article->unit_content), $article->stock_managed ? 'ja' : 'nee', implode('; ', $aliases[$article->id] ?? []),
                $article->description, $article->notes, $keywords[$article->id] ?? '',
                ArticleImport::shippingClassCell($article->shipping_class_id, $article->shipping_class_auto, $classes),
                $brands[$article->main_group_id ?? ''] ?? '', $kinds[$article->sub_group_id ?? ''] ?? '',
                $article->is_group ? $article->code : ($groups[$article->group_id ?? ''] ?? ''),
                $supplier['name'], $supplier['sku'], $article->archived_at === null ? 'actief' : 'gearchiveerd',
            ];
            if ($article->is_group) {
                foreach ($groupBlank as $index) {
                    $row[$index] = '';
                }
            }
            $rows[] = $row;
        }

        /** @var array{name: string, header: list<string>, rows: list<list<bool|float|int|string|null>>} $sheet */
        $sheet = ['name' => 'Artikelen', 'header' => $header, 'rows' => $rows];

        return $this->writer->build([SensitiveData::withoutMoney($sheet, $viewer)]);
    }

    private static function euros(?int $cents): ?float
    {
        return $cents === null ? null : round($cents / 100, 2);
    }

    private static function decimal(?string $value): ?string
    {
        return $value === null ? null : rtrim(rtrim($value, '0'), '.');
    }

    /**
     * @return array<string, string> category id to the path "Main > Second > Third"
     */
    private function categoryPaths(): array
    {
        $all = [];
        foreach (Category::query()->get(['id', 'parent_id', 'name']) as $category) {
            $all[$category->id] = $category;
        }
        $paths = [];
        foreach ($all as $id => $category) {
            $names = [];
            for ($step = $category, $guard = 0; $step !== null && $guard < Category::MAX_LEVEL; $step = $all[$step->parent_id ?? ''] ?? null, $guard++) {
                array_unshift($names, trim($step->name));
            }
            $paths[$id] = implode(' > ', $names);
        }

        return $paths;
    }

    /**
     * @return array<string, list<string>>
     */
    private function aliases(): array
    {
        $out = [];
        foreach (ArticleAlias::query()->orderBy('alias')->get(['article_id', 'alias']) as $alias) {
            $out[$alias->article_id][] = $alias->alias;
        }

        return $out;
    }

    /**
     * @return array<string, array{name: string, sku: string}>
     */
    private function preferredSuppliers(): array
    {
        $names = [];
        foreach (Supplier::query()->get(['id', 'name']) as $supplier) {
            $names[$supplier->id] = $supplier->name;
        }
        $out = [];
        foreach (ArticleSupplier::query()->where('preferred', true)->get(['article_id', 'supplier_id', 'supplier_sku']) as $link) {
            $out[$link->article_id] = ['name' => $names[$link->supplier_id] ?? '', 'sku' => $link->supplier_sku];
        }

        return $out;
    }
}
