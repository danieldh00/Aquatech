<?php

namespace App\Domains\Articles;

use App\Support\Legacy\LegacySchema;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Places old articles without an own category (`stock_items.category_id` empty) in a category here, from the shop
 * category they had in the old app: the categories of the linked WooCommerce product, else the old field
 * "Webshopcategorie" (`shop_categories`). The old shop placed them by those names; without this step every such
 * article lands under "Overig" in the shop on the new API.
 *
 * A name matches a category here on its name (case does not matter, level 2 or deeper, not archived). The old menu
 * adds the ancestors of a name, so a deep menu name still finds its second-level category. The deepest match wins;
 * a name that fits two categories only counts when one of them sits under another matched name. No match = the
 * article stays without category (counted). An article that has a category here is never changed.
 */
final class LegacyCategoryPlacement
{
    /**
     * @return array{placed: int, unmatched: int, without_names: int}
     */
    public function run(LegacySchema $legacy, string $tenantId): array
    {
        $counts = ['placed' => 0, 'unmatched' => 0, 'without_names' => 0];
        $open = Article::query()->whereNull('category_id')->pluck('id')->filter(static fn (mixed $id): bool => is_string($id))->flip()->all();
        if ($open === [] || ! $legacy->has('stock_items')) {
            return $counts;
        }
        $categories = Category::query()->whereNull('archived_at')->where('level', '>=', Category::MIN_ARTICLE_LEVEL)
            ->get(['id', 'parent_id', 'level', 'name']);
        $byName = [];
        foreach ($categories as $category) {
            $byName[Str::lower(trim($category->name))][] = $category;
        }
        $parentNames = [];
        foreach (Category::query()->get(['id', 'name']) as $category) {
            $parentNames[$category->id] = Str::lower(trim($category->name));
        }
        $ancestors = $this->menuAncestors($legacy, $tenantId);

        $query = DB::table($this->qualified($legacy, 'stock_items').' as i')->where('i.tenant_id', $tenantId)->orderBy('i.id');
        $columns = ['i.id'];
        $hasProducts = $legacy->has('shop_products') && $legacy->hasColumn('stock_items', 'shop_product_id');
        if ($hasProducts) {
            $query->leftJoin($this->qualified($legacy, 'shop_products').' as p', static function (JoinClause $join): void {
                $join->on('p.tenant_id', '=', 'i.tenant_id')->on('p.id', '=', 'i.shop_product_id');
            });
            $columns[] = 'p.categories as product_categories';
        }
        if ($legacy->hasColumn('stock_items', 'shop_categories')) {
            $columns[] = 'i.shop_categories';
        }

        DB::transaction(function () use ($query, $columns, $open, $byName, $parentNames, $ancestors, &$counts): void {
            foreach ($query->select($columns)->cursor() as $row) {
                $id = is_scalar($row->id) ? (string) $row->id : '';
                if (! isset($open[$id])) {
                    continue;
                }
                $names = $this->names($row->product_categories ?? null);
                if ($names === []) {
                    $names = $this->names($row->shop_categories ?? null);
                }
                if ($names === []) {
                    $counts['without_names']++;

                    continue;
                }
                $wanted = $names;
                foreach ($names as $name) {
                    array_push($wanted, ...($ancestors[$name] ?? []));
                }
                $categoryId = $this->pick(array_values(array_unique($wanted)), $byName, $parentNames);
                if ($categoryId === null) {
                    $counts['unmatched']++;

                    continue;
                }
                Article::query()->whereKey($id)->whereNull('category_id')->update(['category_id' => $categoryId]);
                $counts['placed']++;
            }
        });

        return $counts;
    }

    /**
     * The deepest category whose name is wanted; with the same name more than once only the one under another wanted name.
     *
     * @param  list<string>  $wanted
     * @param  array<string, list<Category>>  $byName
     * @param  array<string, string>  $parentNames
     */
    private function pick(array $wanted, array $byName, array $parentNames): ?string
    {
        $best = null;
        foreach ($wanted as $name) {
            $matches = $byName[$name] ?? [];
            if (count($matches) > 1) {
                $matches = array_values(array_filter($matches, static fn (Category $category): bool => $category->parent_id !== null
                    && in_array($parentNames[$category->parent_id] ?? '', $wanted, true)));
            }
            if (count($matches) !== 1) {
                continue;
            }
            if ($best === null || $matches[0]->level > $best->level) {
                $best = $matches[0];
            }
        }

        return $best?->id;
    }

    /**
     * Category names from an old JSON list (`["Sproeiers","Pop-up sproeiers"]`), lower case and trimmed.
     *
     * @return list<string>
     */
    private function names(mixed $json): array
    {
        $list = is_string($json) ? json_decode($json, true) : null;
        if (! is_array($list)) {
            return [];
        }
        $names = [];
        foreach ($list as $name) {
            if (is_string($name) && trim($name) !== '') {
                $names[] = Str::lower(trim($name));
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Per menu name (lower case) the names of its ancestors in the old webshop menu (published, else draft).
     *
     * @return array<string, list<string>>
     */
    private function menuAncestors(LegacySchema $legacy, string $tenantId): array
    {
        if (! $legacy->has('shop_content')) {
            return [];
        }
        $row = $legacy->table('shop_content')->where('tenant_id', $tenantId)->where('key', 'menu')->first(['draft', 'published']);
        $tree = json_decode(is_string($row?->published) ? $row->published : (is_string($row?->draft) ? $row->draft : '[]'), true);
        $ancestors = [];
        $this->walk($tree, [], $ancestors);

        return $ancestors;
    }

    /**
     * @param  list<string>  $path  names of the ancestors of these nodes
     * @param  array<string, list<string>>  $ancestors
     */
    private function walk(mixed $nodes, array $path, array &$ancestors): void
    {
        foreach (is_array($nodes) ? $nodes : [] as $node) {
            if (! is_array($node) || ! is_string($node['name'] ?? null)) {
                continue;
            }
            $name = Str::lower(trim($node['name']));
            $ancestors[$name] = array_values(array_unique([...($ancestors[$name] ?? []), ...$path]));
            $this->walk($node['children'] ?? null, [...$path, $name], $ancestors);
        }
    }

    /** `schema.table` of the old app, checked by LegacySchema::table. */
    private function qualified(LegacySchema $legacy, string $table): string
    {
        $from = $legacy->table($table)->from;

        return is_string($from) ? $from : $table;
    }
}
