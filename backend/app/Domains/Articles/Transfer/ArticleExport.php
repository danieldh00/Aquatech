<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleAlias;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\Kind;
use App\Domains\Team\SensitiveData;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use App\Support\Spreadsheet\SpreadsheetException;
use App\Support\Spreadsheet\XlsxWriter;

/**
 * Articles (all, or a selection) as an Excel file with the same columns as the import, so it can be changed and read back in, and
 * a few columns that only inform. Their suppliers are on a second sheet, one row per article per supplier (TAK-0674). Money is shown in euros; the amounts in the database stay in cents.
 */
final class ArticleExport
{
    private const array SELECT = [
        'id', 'code', 'name', 'unit', 'ean', 'manufacturer_code', 'category_id', 'vat_rate', 'revenue_group', 'cost_price_cents', 'transport_cost_cents', 'sale_price_cents',
        'business_price_cents', 'price_mode', 'price_factor', 'weight_grams', 'unit_content', 'stock_managed', 'description', 'notes',
        'sub_group_id', 'is_group', 'group_id', 'archived_at', 'shipping_class_id', 'shipping_class_auto',
    ];

    public function __construct(private readonly XlsxWriter $writer, private readonly ArticleExtras $extras, private readonly SupplierSheet $supplierSheet) {}

    /**
     * @throws SpreadsheetException when there are more articles than the import can read back
     */
    public function build(?User $viewer = null, ArticleSelection $selection = new ArticleSelection): string
    {
        $count = $selection->query()->count();
        if ($count > ArticleImport::MAX_ROWS) {
            throw new SpreadsheetException(ArticleText::get('export_too_many', ['count' => $count, 'max' => ArticleImport::MAX_ROWS]));
        }
        $paths = Category::paths();
        $aliases = $this->aliases();
        $keywords = array_filter(ShopArticleTerms::query()->whereNotNull('keywords')->pluck('keywords', 'article_id')->all(), is_string(...));
        $classes = [];
        foreach (ShippingClass::query()->get(['id', 'name']) as $class) {
            $classes[$class->id] = $class->name;
        }
        $kinds = array_filter(Kind::query()->pluck('name', 'id')->all(), is_string(...));
        $groups = array_filter(Article::query()->where('is_group', true)->pluck('code', 'id')->all(), is_string(...));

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
        $forSuppliers = [];
        foreach ($selection->query()->select(self::SELECT)->orderBy('code')->orderBy('id')->lazy(500)->chunk(500) as $articles) {
            $codes = [];
            foreach ($articles as $article) {
                $codes[$article->id] = $article->manufacturer_code;
            }
            $this->extras->load($codes);
            foreach ($articles as $article) {
                $extra = $this->extras->current($article->id);
                $row = [
                    $article->code, $article->name, $article->unit, $extra['brand'], $article->ean ?? '', $extra['manufacturer_code'], $paths[$article->category_id ?? '']['path'] ?? '',
                    $article->vat_rate, $article->revenue_group, self::euros($article->cost_price_cents), self::euros($article->transport_cost_cents),
                    self::euros($article->sale_price_cents),
                    self::euros($article->business_price_cents), $article->price_mode, self::decimal($article->price_factor), $article->weight_grams,
                    self::decimal($article->unit_content), $article->stock_managed ? 'ja' : 'nee',
                    (int) $extra['shop_pack'], (float) $extra['min_stock'], $extra['max_stock'] === '' ? null : (float) $extra['max_stock'], implode('; ', $aliases[$article->id] ?? []),
                    $article->description, $article->notes, $keywords[$article->id] ?? '',
                    ArticleImport::shippingClassCell($article->shipping_class_id, $article->shipping_class_auto, $classes),
                    $kinds[$article->sub_group_id ?? ''] ?? '',
                    $article->is_group ? $article->code : ($groups[$article->group_id ?? ''] ?? ''),
                    $article->archived_at === null ? 'actief' : 'gearchiveerd',
                ];
                if ($article->is_group) {
                    $row = self::blanked($row, $groupBlank);
                } else {
                    $forSuppliers[$article->id] = ['code' => $article->code, 'name' => $article->name, 'archived' => $article->archived_at !== null];
                }
                $rows[] = $row;
            }
        }

        // Who does not see purchase prices cannot change suppliers either, so that sheet stays out.
        $withSuppliers = ! SensitiveData::hides(SensitiveData::PURCHASE, $viewer);
        // The stock limits belong to the right for stock.
        $drop = $viewer === null || $viewer->hasRight('voorraad.inzien') ? [] : array_intersect($header, [ArticleExtras::LABELS['min_stock'], ArticleExtras::LABELS['max_stock']]);
        $articles = [
            'name' => ArticleImport::SHEET,
            'header' => array_values(array_diff_key($header, $drop)),
            'rows' => $drop === [] ? $rows : array_map(static fn (array $row): array => array_values(array_diff_key($row, $drop)), $rows),
        ];
        $sheets = [SensitiveData::withoutMoney($articles, $viewer)];
        if ($withSuppliers) {
            $sheets[] = ['name' => SupplierSheet::NAME, 'header' => SupplierSheet::header(), 'rows' => $this->supplierSheet->rows($forSuppliers)];
        }

        return $this->writer->build(ArticleImport::withChoices($sheets, $withSuppliers));
    }

    /**
     * @param  list<bool|float|int|string|null>  $row
     * @param  list<int>  $blank
     * @return list<bool|float|int|string|null>
     */
    private static function blanked(array $row, array $blank): array
    {
        $out = [];
        foreach ($row as $index => $cell) {
            $out[] = in_array($index, $blank, true) ? '' : $cell;
        }

        return $out;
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
}
