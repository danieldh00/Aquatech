<?php

namespace App\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Support\Spreadsheet\XlsxWriter;

/**
 * The sheet to count with (TAK-0029): the stock-kept articles, optionally of one category and the categories below it,
 * with the columns that `CountSheet` reads back in (Geteld aantal, Inkoopprijs, Inkoopdatum, Opmerking telling). Geteld
 * aantal starts empty, so an article that is not counted is skipped on import.
 */
final class CountSheetExport
{
    public const array HEADER = ['Code', 'Naam', 'Categorie', 'Eenheid', 'Locatie', 'Voorraad nu', 'Geteld aantal', 'Inkoopprijs', 'Inkoopdatum', 'Opmerking telling'];

    public function __construct(private readonly XlsxWriter $writer) {}

    /**
     * @param  string|null  $categoryId  Only this category and its children; null for all.
     */
    public function build(?string $categoryId): string
    {
        $paths = [];
        $children = [];
        foreach (Category::query()->get(['id', 'parent_id', 'name']) as $category) {
            $paths[$category->id] = $category;
            $children[(string) $category->parent_id][] = $category->id;
        }
        $wanted = $categoryId === null ? null : $this->withChildren($categoryId, $children);

        $levels = StockLevel::query()->pluck('on_hand', 'article_id')->all();
        $locations = StockLevel::query()->pluck('location', 'article_id')->all();

        $query = Article::query()->select(['id', 'code', 'name', 'unit', 'category_id', 'cost_price_cents'])
            ->where('is_group', false)->where('stock_managed', true)->whereNull('archived_at');
        if ($wanted !== null) {
            $query->whereIn('category_id', $wanted);
        }

        /** @var list<list<bool|float|int|string|null>> $rows */
        $rows = [];
        foreach ($query->orderBy('code')->lazyById(500) as $article) {
            $rows[] = [
                $article->code, $article->name, $this->pathOf($article->category_id, $paths), $article->unit, $locations[$article->id] ?? '',
                isset($levels[$article->id]) ? (float) $levels[$article->id] : 0.0, null,
                $article->cost_price_cents === null ? null : round($article->cost_price_cents / 100, 2), null, null,
            ];
        }

        return $this->writer->build([['name' => 'Telling', 'header' => self::HEADER, 'rows' => $rows]]);
    }

    /**
     * @param  array<string, list<string>>  $children
     * @return list<string>
     */
    private function withChildren(string $categoryId, array $children): array
    {
        $ids = [$categoryId];
        foreach ($children[$categoryId] ?? [] as $child) {
            array_push($ids, ...$this->withChildren($child, $children));
        }

        return $ids;
    }

    /**
     * @param  array<string, Category>  $categories
     */
    private function pathOf(?string $categoryId, array $categories): string
    {
        $parts = [];
        $category = $categoryId === null ? null : ($categories[$categoryId] ?? null);
        while ($category !== null) {
            array_unshift($parts, $category->name);
            $category = $category->parent_id === null ? null : ($categories[$category->parent_id] ?? null);
        }

        return implode(' > ', $parts);
    }
}
