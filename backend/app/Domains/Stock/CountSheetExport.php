<?php

namespace App\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Category;
use App\Domains\Articles\CategoryScope;
use App\Domains\Team\SensitiveData;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;

/**
 * The sheet to count with (TAK-0029): the stock-kept articles, optionally of one category and the categories below it, of one supplier or brand, or only with stock on hand,
 * with the columns that `CountSheet` reads back in (Geteld aantal, Inkoopprijs, Inkoopdatum, Opmerking telling). Geteld
 * aantal starts empty, so an article that is not counted is skipped on import. Inkoopprijs starts empty too: a price
 * filled in here would put back an old price on import (Melding: TAK-0522). A sub-article without a category or brand of its
 * own follows its article group (Melding: TAK-0675).
 */
final class CountSheetExport
{
    public const array HEADER = ['Code', 'Naam', 'Categorie', 'Eenheid', 'Locatie', 'Voorraad nu', 'Geteld aantal', 'Inkoopprijs', 'Inkoopdatum', 'Opmerking telling'];

    public function __construct(private readonly XlsxWriter $writer) {}

    /**
     * @param  string|null  $categoryId  Only this category and its children; null for all.
     * @param  string|null  $supplierId  Only articles linked to this supplier.
     * @param  string|null  $brandId  Only articles of this brand (main group).
     * @param  bool  $onlyWithStock  Only articles with stock on hand now.
     */
    public function build(?string $categoryId, ?string $supplierId = null, ?string $brandId = null, bool $onlyWithStock = false, ?User $viewer = null): string
    {
        $paths = [];
        foreach (Category::query()->get(['id', 'parent_id', 'name']) as $category) {
            $paths[$category->id] = $category;
        }
        $wanted = $categoryId === null ? null : CategoryScope::withChildren([$categoryId]);

        /** @var array<string, float> $levels */
        $levels = [];
        /** @var array<string, string> $locations */
        $locations = [];
        foreach (StockLevel::query()->get(['article_id', 'on_hand', 'location']) as $level) {
            $levels[(string) $level->article_id] = (float) (is_numeric($level->on_hand) ? $level->on_hand : 0);
            $locations[(string) $level->article_id] = (string) $level->location;
        }

        $query = Article::query()->select(['id', 'code', 'name', 'unit', 'group_id', 'category_id'])
            ->where('is_group', false)->where('stock_managed', true)->whereNull('archived_at');
        if ($wanted !== null) {
            $query->ownOrOfGroup('category_id', $wanted);
        }
        if ($supplierId !== null) {
            $query->whereIn('id', ArticleSupplier::query()->where('supplier_id', $supplierId)->select('article_id'));
        }
        if ($brandId !== null) {
            $query->ownOrOfGroup('main_group_id', [$brandId]);
        }

        /** @var array<string, string> $groupCategories */
        $groupCategories = Article::query()->where('is_group', true)->whereNotNull('category_id')->pluck('category_id', 'id')->all();

        /** @var list<list<float|string|null>> $rows */
        $rows = [];
        foreach ($query->orderBy('code')->orderBy('id')->lazy(500) as $article) {
            if ($onlyWithStock && ($levels[$article->id] ?? 0.0) <= 0.0) {
                continue;
            }
            $rows[] = [
                (string) $article->code, (string) $article->name, $this->pathOf($article->category_id ?? $groupCategories[$article->group_id ?? ''] ?? null, $paths), (string) $article->unit, $locations[$article->id] ?? '',
                $levels[$article->id] ?? 0.0, null, null, null, null,
            ];
        }

        return $this->writer->build(SensitiveData::sheets([['name' => 'Telling', 'header' => self::HEADER, 'rows' => $rows]], [SensitiveData::PURCHASE => ['Inkoopprijs', 'Inkoopdatum']], $viewer));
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
