<?php

namespace App\Domains\Articles\PumpCurves;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Articles\Specifications\SpecValues;
use Illuminate\Support\Facades\DB;

/**
 * Pump curves (Melding: TAK-0637): which categories have them (the switch in Beheer > Artikelen: specificaties, which every
 * category below follows, like an attribute) and the measuring points per article. Points stay stored when the switch
 * goes off; then they show nowhere.
 *
 * @phpstan-type Point array{flow: float, head: float}
 * @phpstan-type CurveRow array{id: string, code: string, name: string, label: string, points: list<Point>, note: string, pending: bool}
 */
final class PumpCurves
{
    public const int MIN_POINTS = 2;

    public const int MAX_POINTS = 40;

    /** More than any pump: a higher number is a mistake. */
    public const int MAX_VALUE = 10_000;

    /** @var array<string, array{parent: string|null, on: bool}>|null */
    private ?array $categories = null;

    public function __construct(private readonly SpecValues $values) {}

    /** The category that switches the pump curve on for this one: itself or the nearest one above it; null when it is off. */
    public function sourceOf(?string $categoryId): ?string
    {
        if ($this->categories === null) {
            $this->categories = [];
            foreach (Category::query()->select(['id', 'parent_id', 'pump_curve'])->get() as $category) {
                $this->categories[$category->id] = ['parent' => $category->parent_id, 'on' => $category->pump_curve];
            }
        }
        for ($depth = 0; $categoryId !== null && $depth < Category::MAX_LEVEL; $depth++) {
            if ($this->categories[$categoryId]['on'] ?? false) {
                return $categoryId;
            }
            $categoryId = $this->categories[$categoryId]['parent'] ?? null;
        }

        return null;
    }

    /** Forget the categories (after a change in the same request). */
    public function forget(): void
    {
        $this->categories = null;
    }

    public function isOn(Article $article): bool
    {
        return $this->sourceOf($article->category_id ?? $this->values->ownerOf($article)->category_id) !== null;
    }

    /**
     * The articles of the block "Pompcurve" with their points: an article itself, or the active sub-articles of an article group.
     *
     * @return list<CurveRow>
     */
    public function rows(Article $article): array
    {
        $grid = $this->values->grid($article);
        $rows = $article->group_id === null ? $grid['rows'] : array_values(array_filter($grid['rows'], static fn (array $row): bool => $row['id'] === $article->id));
        // An archived sub-article is not in the list of its group, but its own screen shows it.
        $rows = $rows === [] && ! $article->is_group ? [['id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'label' => '']] : $rows;
        $ids = array_column($rows, 'id');
        $points = $this->points($ids);
        $filledIn = PumpCurve::query()->select(['article_id', 'points', 'note', 'pending'])->whereIn('article_id', $ids)->where(static fn ($query) => $query->where('note', '!=', '')->orWhere('pending', true))->get()->keyBy('article_id');

        return array_map(static fn (array $row): array => [
            'id' => $row['id'], 'code' => $row['code'], 'name' => $row['name'], 'label' => $row['label'], 'points' => $points[$row['id']] ?? self::numbers($filledIn->get($row['id'])->points ?? []),
            'note' => $filledIn->get($row['id'])->note ?? '', 'pending' => $filledIn->get($row['id'])->pending ?? false,
        ], $rows);
    }

    /**
     * The stored points of these articles; an article without points, or with points that somebody still has to check, is left out.
     *
     * @param  list<string>  $articleIds
     * @return array<string, list<Point>>
     */
    public function points(array $articleIds): array
    {
        $result = [];
        foreach (array_chunk(array_values(array_unique($articleIds)), 1000) as $chunk) {
            foreach (PumpCurve::query()->select(['article_id', 'points'])->whereIn('article_id', $chunk)->where('note', '')->where('pending', false)->get() as $curve) {
                $result[$curve->article_id] = self::numbers($curve->points);
            }
        }

        return $result;
    }

    /**
     * @param  list<array{flow: int|float, head: int|float}>  $points
     * @return list<Point>
     */
    private static function numbers(array $points): array
    {
        return array_map(static fn (array $point): array => ['flow' => (float) $point['flow'], 'head' => (float) $point['head']], $points);
    }

    /**
     * Stores the points per article, sorted by flow; an empty list removes them. A user saved them, so they need no check any more.
     *
     * @param  array<string, list<Point>>  $curves
     */
    public function save(array $curves): void
    {
        DB::transaction(static function () use ($curves): void {
            foreach ($curves as $articleId => $points) {
                if ($points === []) {
                    PumpCurve::query()->where('article_id', $articleId)->delete();

                    continue;
                }
                usort($points, static fn (array $left, array $right): int => $left['flow'] <=> $right['flow']);
                PumpCurve::query()->updateOrCreate(['article_id' => $articleId], ['points' => $points, 'note' => '', 'pending' => false]);
            }
        });
    }

    /**
     * For the webshop: the points of the articles whose category has the switch on.
     *
     * @param  array<string, string|null>  $categoryOf  article id => category id
     * @return array<string, list<Point>>
     */
    public function forShop(array $categoryOf): array
    {
        $ids = array_keys(array_filter($categoryOf, fn (?string $categoryId): bool => $this->sourceOf($categoryId) !== null));

        return $ids === [] ? [] : $this->points($ids);
    }
}
