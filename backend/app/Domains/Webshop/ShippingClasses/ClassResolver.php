<?php

namespace App\Domains\Webshop\ShippingClasses;

use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;

/**
 * Which shipping class applies (Melding: TAK-0080, ADR 0152). The class of an article is its own class, else that of
 * its article group, else the default of its category or a category above it. The class of a line is the heaviest of
 * the packaging class (if the line is in a packaging with a class of its own), the article class and the quantity
 * switch (the total quantity of that article over all lines, in base units, from the switch quantity on). A
 * sub-article without its own quantity switch uses the one of its article group.
 *
 * @phpstan-import-type ClassRow from ShippingClasses
 *
 * @phpstan-type Source array{class_id: string|null, source: string, source_name: string|null}
 * @phpstan-type ArticleRow array{id: string, name: string, group_id: string|null, category_id: string|null, shipping_class_id: string|null, shipping_switch_qty: int|null, shipping_switch_class_id: string|null, packaging_classes: array<string, string>}
 * @phpstan-type Line array{article_id: string, base_qty: int, packaging_code: string|null}
 */
final class ClassResolver
{
    /** Where an article class comes from. */
    public const string FROM_ARTICLE = 'artikel';

    public const string FROM_GROUP = 'artikelgroep';

    public const string FROM_CATEGORY = 'categorie';

    public const string FROM_NONE = 'geen';

    /** @var array<string, array{parent_id: string|null, shipping_class_id: string|null, name: string}>|null */
    private ?array $categories = null;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * The class of every line (null when nothing gives it a class), in the order of the lines.
     *
     * @param  list<Line>  $lines
     * @param  list<ClassRow>  $classes
     * @return list<ClassRow|null>
     */
    public function forLines(array $lines, array $classes): array
    {
        if ($lines === [] || $classes === []) {
            return array_fill(0, count($lines), null);
        }
        $byId = array_column($classes, null, 'id');
        $articles = $this->articles(array_column($lines, 'article_id'));
        $totals = [];
        foreach ($lines as $line) {
            $totals[$line['article_id']] = ($totals[$line['article_id']] ?? 0) + $line['base_qty'];
        }
        $result = [];
        foreach ($lines as $line) {
            $article = $articles[$line['article_id']] ?? null;
            if ($article === null) {
                $result[] = null;

                continue;
            }
            $group = $article['group_id'] !== null ? ($articles[$article['group_id']] ?? null) : null;
            $candidates = [$this->articleSource($article, $group)['class_id']];
            if ($line['packaging_code'] !== null) {
                $candidates[] = $article['packaging_classes'][$line['packaging_code']] ?? null;
            }
            [$switchQty, $switchClass] = $article['shipping_switch_qty'] !== null
                ? [$article['shipping_switch_qty'], $article['shipping_switch_class_id']]
                : [$group['shipping_switch_qty'] ?? null, $group['shipping_switch_class_id'] ?? null];
            if ($switchQty !== null && $totals[$line['article_id']] >= $switchQty) {
                $candidates[] = $switchClass;
            }
            $result[] = self::heaviest(array_map(static fn (?string $id): ?array => $id === null ? null : ($byId[$id] ?? null), $candidates));
        }

        return $result;
    }

    /**
     * Where the class of one article comes from, for the article screen ("Nu geldt: ... (van categorie ...)").
     *
     * @return Source
     */
    public function sourceOf(string $articleId): array
    {
        $articles = $this->articles([$articleId]);
        $article = $articles[$articleId] ?? null;
        if ($article === null) {
            return ['class_id' => null, 'source' => self::FROM_NONE, 'source_name' => null];
        }

        return $this->articleSource($article, $article['group_id'] !== null ? ($articles[$article['group_id']] ?? null) : null);
    }

    /**
     * The heaviest class (highest order) of the candidates, or null when none has a class.
     *
     * @param  list<ClassRow|null>  $candidates
     * @return ClassRow|null
     */
    public static function heaviest(array $candidates): ?array
    {
        $best = null;
        foreach ($candidates as $candidate) {
            if ($candidate !== null && ($best === null || $candidate['sort'] > $best['sort'])) {
                $best = $candidate;
            }
        }

        return $best;
    }

    /**
     * The class of an article: own, then its article group, then its category chain (the article's category, or the
     * group's when the article has none).
     *
     * @param  ArticleRow  $article
     * @param  ArticleRow|null  $group
     * @return Source
     */
    private function articleSource(array $article, ?array $group): array
    {
        if ($article['shipping_class_id'] !== null) {
            return ['class_id' => $article['shipping_class_id'], 'source' => self::FROM_ARTICLE, 'source_name' => null];
        }
        if ($group !== null && $group['shipping_class_id'] !== null) {
            return ['class_id' => $group['shipping_class_id'], 'source' => self::FROM_GROUP, 'source_name' => $group['name']];
        }
        $categories = $this->categories();
        $categoryId = $article['category_id'] ?? $group['category_id'] ?? null;
        for ($depth = 0; $categoryId !== null && $depth < 5; $depth++) {
            $category = $categories[$categoryId] ?? null;
            if ($category === null) {
                break;
            }
            if ($category['shipping_class_id'] !== null) {
                return ['class_id' => $category['shipping_class_id'], 'source' => self::FROM_CATEGORY, 'source_name' => $category['name']];
            }
            $categoryId = $category['parent_id'];
        }

        return ['class_id' => null, 'source' => self::FROM_NONE, 'source_name' => null];
    }

    /**
     * The articles and their article groups, by id.
     *
     * @param  list<string>  $ids
     * @return array<string, ArticleRow>
     */
    private function articles(array $ids): array
    {
        $rows = $this->fetch(array_values(array_unique($ids)));
        $groupIds = array_values(array_diff(array_filter(array_column($rows, 'group_id')), array_keys($rows)));

        return $groupIds === [] ? $rows : $rows + $this->fetch($groupIds);
    }

    /**
     * @param  list<string>  $ids
     * @return array<string, ArticleRow>
     */
    private function fetch(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = [];
        $found = DB::table('articles')
            ->where('tenant_id', $this->tenancy->id())
            ->whereIn('id', $ids)
            ->get(['id', 'name', 'group_id', 'category_id', 'shipping_class_id', 'shipping_switch_qty', 'shipping_switch_class_id', 'shipping_packaging_classes']);
        foreach ($found as $row) {
            /** @var object{id: string, name: string, group_id: string|null, category_id: string|null, shipping_class_id: string|null, shipping_switch_qty: int|string|null, shipping_switch_class_id: string|null, shipping_packaging_classes: string|null} $row */
            $map = json_decode(is_string($row->shipping_packaging_classes) ? $row->shipping_packaging_classes : '{}', true);
            $rows[$row->id] = [
                'id' => $row->id,
                'name' => $row->name,
                'group_id' => $row->group_id,
                'category_id' => $row->category_id,
                'shipping_class_id' => $row->shipping_class_id,
                'shipping_switch_qty' => $row->shipping_switch_qty === null ? null : (int) $row->shipping_switch_qty,
                'shipping_switch_class_id' => $row->shipping_switch_class_id,
                'packaging_classes' => self::packagingMap($map),
            ];
        }

        return $rows;
    }

    /**
     * The packaging classes as code => class id; json_decode turns a numeric code into an integer key, so cast back.
     *
     * @return array<string, string>
     */
    public static function packagingMap(mixed $map): array
    {
        $clean = [];
        foreach (is_array($map) ? $map : [] as $code => $classId) {
            if (is_string($classId)) {
                $clean[(string) $code] = $classId;
            }
        }

        return $clean;
    }

    /**
     * Every category of the tenant with its parent and default class (a small table, read once).
     *
     * @return array<string, array{parent_id: string|null, shipping_class_id: string|null, name: string}>
     */
    private function categories(): array
    {
        if ($this->categories === null) {
            $this->categories = [];
            foreach (DB::table('item_categories')->where('tenant_id', $this->tenancy->id())->get(['id', 'parent_id', 'shipping_class_id', 'name']) as $row) {
                /** @var object{id: string, parent_id: string|null, shipping_class_id: string|null, name: string} $row */
                $this->categories[$row->id] = [
                    'parent_id' => $row->parent_id,
                    'shipping_class_id' => $row->shipping_class_id,
                    'name' => $row->name,
                ];
            }
        }

        return $this->categories;
    }
}
