<?php

namespace App\Domains\Articles\Transfer;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Brand;
use App\Domains\Articles\SubItems\ManufacturerNumber;
use App\Domains\Stock\CountImport;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockSettings;
use App\Domains\Webshop\ShopArticleTerms;
use App\Domains\Webshop\ShopPricer;
use App\Domains\Webshop\WholesaleTerms;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The columns of the article file that the article form does not have (Melding: TAK-0674): brand, Fabrikantcode, the order quantity
 * of the webshop and the minimum and maximum stock. Every value is text here, as it stands in the cell.
 *
 * The brand is the one of the article screen and of "Bulk bewerken" (webshop terms), not the brand inside a speaking code.
 */
final class ArticleExtras
{
    /** Column key => label in the check. */
    public const array LABELS = [
        'brand' => 'Merk', 'manufacturer_code' => 'Fabrikantcode', 'shop_pack' => 'Bestellen per webshop', 'min_stock' => 'Minimum voorraad', 'max_stock' => 'Maximum voorraad',
    ];

    /** Longest brand on an article; a brand of Beheer may be longer. */
    private const int MAX_BRAND = 60;

    /** @var array<string, array<string, string>> article id => current values */
    private array $current = [];

    /** @var array<string, int> article id => minimum order of the webshop that someone chose, 1 when it only follows the pack */
    private array $shopMinimum = [];

    /** @var array<string, int> article id => minimum order of the webshop as it is now */
    private array $shopMinimumNow = [];

    /** @var array<string, string> lower case name => name */
    private array $brands = [];

    /** @var array<string, string> key of a manufacturer number => article id, or "line N" for one in the file */
    private array $numbers = [];

    public function __construct(private readonly StockSettings $stock) {}

    /**
     * The brands an article can have: those of Beheer and the ones already in use on articles.
     *
     * @return array<string, string> lower case name => name
     */
    public static function brands(): array
    {
        $names = [];
        foreach (ShopArticleTerms::query()->whereNotNull('brand')->distinct()->orderBy('brand')->pluck('brand') as $name) {
            if (is_string($name) && trim($name) !== '') {
                $names[Str::lower(trim($name))] = trim($name);
            }
        }
        // The spelling of Beheer wins.
        foreach (Brand::query()->whereNull('archived_at')->pluck('name') as $name) {
            if (is_string($name) && trim($name) !== '' && mb_strlen(trim($name)) <= self::MAX_BRAND) {
                $names[Str::lower(trim($name))] = trim($name);
            }
        }
        asort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /**
     * Reads the current values of these articles at once; those of the previous block go.
     *
     * @param  array<string, string>  $codes  article id => manufacturer code
     */
    public function load(array $codes): void
    {
        $ids = array_keys($codes);
        $this->current = [];
        $stock = $this->stock->of($ids);
        $terms = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (ShopArticleTerms::query()->whereIn('article_id', $chunk)->get(['article_id', 'brand', 'pack_size', 'min_qty']) as $row) {
                $terms[$row->article_id] = ['brand' => $row->brand ?? '', 'pack' => $row->pack_size];
                // A minimum that is just the pack follows the pack; only a minimum of its own stays.
                $this->shopMinimum[$row->article_id] = $row->min_qty === $row->pack_size ? 1 : $row->min_qty;
                $this->shopMinimumNow[$row->article_id] = $row->min_qty;
            }
        }
        foreach ($codes as $id => $code) {
            $level = $stock[$id] ?? ['min' => 0, 'max' => null];
            $this->current[$id] = [
                'brand' => $terms[$id]['brand'] ?? '',
                'manufacturer_code' => $code,
                'shop_pack' => (string) ($terms[$id]['pack'] ?? 1),
                'min_stock' => Quantity::format($level['min']),
                'max_stock' => $level['max'] === null ? '' : Quantity::format($level['max']),
            ];
        }
    }

    /**
     * What the check needs next to the current values: the known brands and who has the manufacturer numbers of the file.
     *
     * @param  list<string>  $numbers  the Fabrikantcode cells of the file
     */
    public function loadChoices(array $numbers): void
    {
        $this->brands = self::brands();
        $this->numbers = [];
        $keys = array_values(array_unique(array_filter(array_map(ManufacturerNumber::key(...), $numbers), static fn (string $key): bool => $key !== '')));
        foreach (array_chunk($keys, 1000) as $chunk) {
            foreach (Article::query()->where('manufacturer_code', '!=', '')->whereIn(DB::raw(ManufacturerNumber::sqlKey('manufacturer_code')), $chunk)->get(['id', 'manufacturer_code']) as $article) {
                $this->numbers[ManufacturerNumber::key($article->manufacturer_code)] = $article->id;
            }
        }
    }

    /**
     * @return array<string, string>
     */
    public function current(string $articleId): array
    {
        return $this->current[$articleId] ?? array_fill_keys(array_keys(self::LABELS), '');
    }

    /**
     * The filled cells that differ from what the article has. A wrong cell becomes a problem.
     *
     * @param  array<string, string>  $values
     * @param  list<string>  $problems
     * @return array<string, string>
     */
    public function parse(array $values, ?Article $article, int $line, array &$problems): array
    {
        $current = $article === null ? [] : $this->current($article->id);
        $wanted = [];
        $brand = $values['brand'] ?? '';
        if ($brand !== '') {
            $known = Str::lower($brand) === Str::lower($current['brand'] ?? '') ? $current['brand'] : ($this->brands[Str::lower($brand)] ?? null);
            $known === null ? $problems[] = ArticleText::get('import_brand_unknown', ['value' => $brand]) : $wanted['brand'] = $known;
        }
        $number = ManufacturerNumber::clean($values['manufacturer_code'] ?? '');
        if ($number !== '') {
            $key = ManufacturerNumber::key($number);
            $holder = $key === '' ? null : ($this->numbers[$key] ?? null);
            if (mb_strlen($number) > ManufacturerNumber::MAX) {
                $problems[] = ArticleText::get('import_manufacturer_long', ['max' => ManufacturerNumber::MAX]);
            } elseif ($holder !== null && $holder !== $article?->id) {
                $problems[] = ArticleText::get(str_starts_with($holder, 'line ') ? 'import_manufacturer_double' : 'import_manufacturer_taken', ['value' => $number, 'line' => substr($holder, 5)]);
            } else {
                $wanted['manufacturer_code'] = $number;
                if ($key !== '') {
                    $this->numbers[$key] = $article->id ?? 'line '.$line;
                }
            }
        }
        $pack = $values['shop_pack'] ?? '';
        if ($pack !== '') {
            $size = preg_match('/^\d{1,6}$/', $pack) === 1 ? (int) $pack : 0;
            if ($size < 1 || $size > WholesaleTerms::MAX_TERM || $this->minimumFor($article->id ?? '', $size) > ShopPricer::MAX_QTY) {
                $problems[] = ArticleText::get('import_order_qty', ['column' => self::LABELS['shop_pack'], 'value' => $pack, 'max' => ShopPricer::MAX_QTY]);
            } else {
                $wanted['shop_pack'] = (string) $size;
            }
        }
        foreach (['min_stock', 'max_stock'] as $field) {
            $text = $values[$field] ?? '';
            if ($text === '') {
                continue;
            }
            $quantity = CountImport::quantity($text);
            if ($quantity === null || $quantity < 0 || $quantity > Quantity::MAX) {
                $problems[] = ArticleText::get('import_number_invalid', ['column' => self::LABELS[$field], 'value' => $text]);
            } else {
                $wanted[$field] = Quantity::format($quantity);
            }
        }

        return array_filter($wanted, static fn (string $value, string $field): bool => $value !== ($current[$field] ?? null), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param  array<string, string>  $wanted  the answer of parse
     * @return list<array{field: string, label: string, from: string, to: string}>
     */
    public function changes(string $articleId, array $wanted): array
    {
        $current = $this->current($articleId);
        $changes = [];
        foreach ($wanted as $field => $value) {
            $changes[] = ['field' => $field, 'label' => self::LABELS[$field] ?? $field, 'from' => $current[$field] ?? '', 'to' => $value];
        }

        // The minimum order is a multiple of the pack, so an own minimum can move along; the check says so.
        if (isset($wanted['shop_pack'])) {
            $pack = (int) $wanted['shop_pack'];
            [$from, $to] = [$this->shopMinimumNow[$articleId] ?? 1, $this->minimumFor($articleId, $pack)];
            if ($from !== $to && ($this->shopMinimum[$articleId] ?? 1) > 1) {
                $changes[] = ['field' => 'shop_minimum', 'label' => 'Minimale afname webshop', 'from' => (string) $from, 'to' => (string) $to];
            }
        }

        return $changes;
    }

    private function minimumFor(string $articleId, int $pack): int
    {
        return (new WholesaleTerms($pack, $this->shopMinimum[$articleId] ?? 1, []))->minimum();
    }

    /**
     * Call inside the caller's transaction.
     *
     * @param  array<string, string>  $wanted
     */
    public function write(string $articleId, array $wanted): void
    {
        if (isset($wanted['manufacturer_code'])) {
            Article::query()->whereKey($articleId)->update(['manufacturer_code' => $wanted['manufacturer_code']]);
        }
        $terms = [];
        if (isset($wanted['brand'])) {
            $terms['brand'] = $wanted['brand'];
        }
        if (isset($wanted['shop_pack'])) {
            $terms['pack_size'] = (int) $wanted['shop_pack'];
            $terms['min_qty'] = $this->minimumFor($articleId, $terms['pack_size']);
        }
        if ($terms !== []) {
            // One terms row per article; a new row starts unpublished like the article form's first save.
            $row = ShopArticleTerms::query()->where('article_id', $articleId)->first() ?? new ShopArticleTerms;
            $row->forceFill(['article_id' => $articleId, ...$terms])->save();
        }
        $this->stock->save($articleId, isset($wanted['min_stock']) ? Quantity::parse($wanted['min_stock']) : null, isset($wanted['max_stock']) ? Quantity::parse($wanted['max_stock']) : null);
    }
}
