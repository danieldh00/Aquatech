<?php

namespace App\Domains\Webshop\Content;

use App\Domains\Articles\ArticleDirectory;
use App\Domains\Webshop\ShopPricer;

/**
 * The shop categories that the menu tree does not place yet, for the block "Nog niet ingedeeld" in Beheer >
 * Webshop-inhoud > Menu (ADR 0138). Same rule as the shop (`placeIn` in category-tree.js): a product goes to the
 * deepest node whose name or shop category names match one of its category names (own category, parent,
 * grandparent; without own category the old shop category names). A product that matches nothing, or only a
 * heading, stays loose under its heading.
 */
final class UnplacedCategories
{
    public function __construct(private readonly ArticleDirectory $articles, private readonly ShopPricer $pricer) {}

    /**
     * The loose categories with the number of products in them and the heading they fall under (null = none).
     *
     * @param  list<array<array-key, mixed>>  $roots  the menu tree as the shop uses it (draft, else published, else default)
     * @return list<array{name: string, count: int, group: string|null}>
     */
    public function of(array $roots): array
    {
        $index = self::index($roots);
        $categories = $this->articles->categories();
        $loose = [];
        $seen = [];
        foreach ($this->pricer->published($this->articles->orderable()) as ['article' => $article, 'terms' => $terms]) {
            // The shop shows an artikelgroep as one product.
            $product = $article['group_id'] ?? $article['id'];
            if (isset($seen[$product])) {
                continue;
            }
            $seen[$product] = true;
            $names = [];
            $current = $article['category_id'] !== null ? ($categories[$article['category_id']] ?? null) : null;
            for ($depth = 0; $current !== null && $depth < 3; $depth++) {
                $names[] = $current['name'];
                $current = $current['parent_id'] !== null ? ($categories[$current['parent_id']] ?? null) : null;
            }
            if ($names === []) {
                $names = array_values(array_filter($terms->legacy_category_names ?? [], 'is_string'));
            }
            if ($names === []) {
                continue;
            }
            $best = null;
            foreach ($names as $name) {
                $hit = $index[self::key($name)] ?? null;
                if ($hit !== null && ($best === null || $hit['depth'] > $best['depth'])) {
                    $best = $hit;
                }
            }
            if ($best !== null && $best['depth'] > 0) {
                continue;
            }
            $key = self::key($names[0]);
            $loose[$key] ??= ['name' => $names[0], 'count' => 0, 'group' => $best['group'] ?? null];
            $loose[$key]['count']++;
        }
        $list = array_values($loose);
        usort($list, static fn (array $left, array $right): int => strcmp($left['name'], $right['name']));

        return $list;
    }

    /** A comparable form of a category name, as `normalizeName` in the shop: small letters and digits, words split by a space. */
    public static function key(string $name): string
    {
        return str_replace('-', ' ', ContentSanitizer::slugify($name));
    }

    /**
     * Comparable name to the deepest place in the tree with that name.
     *
     * @param  list<array<array-key, mixed>>  $roots
     * @return array<string, array{depth: int, group: string|null}>
     */
    private static function index(array $roots): array
    {
        $index = [];
        $visit = static function (array $node, ?string $group, int $depth) use (&$visit, &$index): void {
            $match = is_array($node['match'] ?? null) && $node['match'] !== [] ? $node['match'] : [$node['name'] ?? ''];
            foreach ($match as $name) {
                $key = self::key(is_string($name) ? $name : '');
                if ($key !== '' && (! isset($index[$key]) || $index[$key]['depth'] < $depth)) {
                    $index[$key] = ['depth' => $depth, 'group' => $group];
                }
            }
            foreach (is_array($node['children'] ?? null) ? $node['children'] : [] as $child) {
                if (is_array($child)) {
                    $visit($child, $group, $depth + 1);
                }
            }
        };
        foreach ($roots as $root) {
            $visit($root, is_string($root['group'] ?? null) ? $root['group'] : null, 0);
        }

        return $index;
    }
}
