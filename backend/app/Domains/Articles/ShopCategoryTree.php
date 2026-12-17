<?php

namespace App\Domains\Articles;

use App\Domains\Webshop\Content\ContentDefaults;
use App\Domains\Webshop\Content\UnplacedCategories;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Builds the own categories of an organisation from the webshop menu tree and places the articles that have no
 * category yet where the webshop shows them today (Melding: TAK-0140).
 *
 * - The tree is the published menu of Beheer > Webshop-inhoud, else the default menu, the same tree the shop uses.
 *   Hidden menu nodes are left out. Every node becomes a category with the exact menu name, at the same level and
 *   in the menu order (at most five levels).
 * - An existing category with the same name (case, accents, "&" versus "en", spaces and a plural "s" ignored) is
 *   reused: it is renamed to the menu name and moved under its menu parent, its articles stay. Existing categories
 *   the menu does not know stay where they are, after the menu categories.
 * - An article (loose or artikelgroep) without own category gets the category of the deepest menu node that matches
 *   one of its old webshop category names, the same rule as the shop (`placeIn` in category-tree.js). A product the
 *   shop puts in "Overig" (only a main category matches, or nothing at all) gets no category: those are left to the
 *   admin. Sub-articles without own category follow their artikelgroep.
 *
 * `apply` returns what it changed, so the migration can undo it exactly.
 *
 * @phpstan-type TreeNode array{name: string, children: list<mixed>}
 * @phpstan-type Undo array{created: list<string>, categories: list<array{id: string, parent_id: string|null, level: int, name: string, sort: int, archived_at: string|null}>, articles: list<string>}
 */
final class ShopCategoryTree
{
    /** Sort offset for existing categories the menu does not know, so they come after the menu categories. */
    private const int OTHER_SORT = 1000;

    /** @var array<string, array{id: string, parent_id: string|null, level: int, name: string, sort: int, archived_at: string|null}> */
    private array $existing = [];

    /** @var array<string, true> */
    private array $claimed = [];

    /**
     * Whether the organisation uses the webshop: at least one article has old webshop category names or published
     * terms. Other organisations (test environments, organisations without a shop) are left alone.
     */
    public function applies(string $tenantId): bool
    {
        return DB::table('shop_article_terms')->where('tenant_id', $tenantId)
            ->where(static fn (Builder $query) => $query->whereNotNull('legacy_category_names')->orWhere('published', true))
            ->exists();
    }

    /**
     * The menu tree the shop uses: the published menu, else the default one.
     *
     * @return list<array<array-key, mixed>>
     */
    public function menuRoots(string $tenantId): array
    {
        $published = DB::table('shop_content')->where('tenant_id', $tenantId)->where('key', 'menu')->value('published');
        $decoded = is_string($published) ? json_decode($published, true) : null;
        $roots = is_array($decoded) && is_array($decoded['roots'] ?? null) ? $decoded['roots'] : ContentDefaults::menuRoots();

        return array_values(array_filter($roots, 'is_array'));
    }

    /**
     * Builds the tree and places the articles. Runs inside the caller's transaction.
     *
     * @param  list<array<array-key, mixed>>  $roots  the menu tree
     * @return array{undo: Undo, categories: int, created: int, placed: int, unplaced: int}
     */
    public function apply(string $tenantId, array $roots): array
    {
        $this->loadExisting($tenantId);
        $undo = ['created' => [], 'categories' => [], 'articles' => []];
        $now = now();

        // 1. The menu tree, top-down so a parent exists before its children.
        $nodeCategory = [];
        $sort = 0;
        $pending = [];
        foreach ($roots as $root) {
            $pending[] = ['node' => $root, 'parent' => null, 'level' => 1, 'sort' => ($sort += 10)];
        }
        while ($pending !== []) {
            ['node' => $node, 'parent' => $parentId, 'level' => $level, 'sort' => $nodeSort] = array_shift($pending);
            $name = self::nameOf($node);
            if ($name === '' || ($node['hidden'] ?? false) === true) {
                continue;
            }
            if ($level > Category::MAX_LEVEL) {
                throw new RuntimeException("Menu category {$name} is deeper than ".Category::MAX_LEVEL.' levels.');
            }
            $id = $this->match($node, $parentId, $level);
            if ($id === null) {
                $id = (string) Str::uuid7();
                DB::table('item_categories')->insert([
                    'id' => $id, 'tenant_id' => $tenantId, 'parent_id' => $parentId, 'level' => $level,
                    'name' => $name, 'sort' => $nodeSort, 'created_at' => $now, 'updated_at' => $now,
                ]);
                $undo['created'][] = $id;
            } else {
                $before = $this->existing[$id];
                if ($before['parent_id'] !== $parentId || $before['level'] !== $level || $before['name'] !== $name || $before['sort'] !== $nodeSort || $before['archived_at'] !== null) {
                    $undo['categories'][] = $before;
                    DB::table('item_categories')->where('tenant_id', $tenantId)->where('id', $id)->update([
                        'parent_id' => $parentId, 'level' => $level, 'name' => $name, 'sort' => $nodeSort,
                        'archived_at' => null, 'updated_at' => $now,
                    ]);
                }
            }
            $this->claimed[$id] = true;
            $nodeCategory[] = ['node' => $node, 'id' => $id, 'level' => $level];
            $childSort = 0;
            foreach (is_array($node['children'] ?? null) ? $node['children'] : [] as $child) {
                if (is_array($child)) {
                    $pending[] = ['node' => $child, 'parent' => $id, 'level' => $level + 1, 'sort' => ($childSort += 10)];
                }
            }
        }

        // 2. Existing categories the menu does not know: after the menu categories, levels follow their parent.
        $this->settleOthers($tenantId, $undo, $now);

        // 3. The articles without own category.
        [$placed, $unplaced] = $this->placeArticles($tenantId, $roots, $nodeCategory, $undo, $now);

        return ['undo' => $undo, 'categories' => count($nodeCategory), 'created' => count($undo['created']), 'placed' => $placed, 'unplaced' => $unplaced];
    }

    /**
     * Undoes an `apply`: articles placed by it lose their category again, moved categories get their old place and
     * name back and created ones are removed.
     *
     * @param  Undo  $undo
     */
    public function undo(string $tenantId, array $undo): void
    {
        $now = now();
        foreach (array_chunk($undo['articles'], 500) as $chunk) {
            DB::table('articles')->where('tenant_id', $tenantId)->whereIn('id', $chunk)->update(['category_id' => null, 'updated_at' => $now]);
        }
        foreach (array_chunk($undo['created'], 500) as $chunk) {
            // Articles placed in a new category since then lose it too: the category goes.
            DB::table('articles')->where('tenant_id', $tenantId)->whereIn('category_id', $chunk)->update(['category_id' => null, 'updated_at' => $now]);
        }
        // A restored row only points at rows that existed before, so the order does not matter.
        foreach ($undo['categories'] as $row) {
            DB::table('item_categories')->where('tenant_id', $tenantId)->where('id', $row['id'])->update([
                'parent_id' => $row['parent_id'], 'level' => $row['level'], 'name' => $row['name'],
                'sort' => $row['sort'], 'archived_at' => $row['archived_at'], 'updated_at' => $now,
            ]);
        }
        // Children before parents: the newest (deepest) were created last.
        foreach (array_reverse($undo['created']) as $id) {
            DB::table('item_categories')->where('tenant_id', $tenantId)->where('id', $id)->delete();
        }
    }

    /**
     * A comparable form of a category name for merging: the shop key without spaces and without a final plural "s",
     * so "Pompbesturing" = "Pomp besturing" and "regensensor" = "regensensors".
     */
    public static function mergeKey(string $name): string
    {
        $key = str_replace(' ', '', UnplacedCategories::key($name));

        return strlen($key) > 3 ? rtrim($key, 's') : $key;
    }

    private function loadExisting(string $tenantId): void
    {
        $this->existing = [];
        $this->claimed = [];
        $rows = DB::table('item_categories')->where('tenant_id', $tenantId)
            ->orderBy('level')->orderBy('sort')->orderBy('created_at')
            ->get(['id', 'parent_id', 'level', 'name', 'sort', 'archived_at']);
        foreach ($rows as $row) {
            $id = self::text($row->id);
            $this->existing[$id] = [
                'id' => $id, 'parent_id' => $row->parent_id === null ? null : self::text($row->parent_id),
                'level' => self::number($row->level), 'name' => self::text($row->name), 'sort' => self::number($row->sort),
                'archived_at' => $row->archived_at === null ? null : self::text($row->archived_at),
            ];
        }
    }

    /**
     * The existing category to reuse for a menu node: one with a matching name under the same parent, else the only
     * unclaimed one with that name anywhere (a category the admin made under another parent). Main categories only
     * match main categories, deeper ones only deeper ones.
     *
     * @param  array<array-key, mixed>  $node
     */
    private function match(array $node, ?string $parentId, int $level): ?string
    {
        $keys = [];
        foreach ([self::nameOf($node), ...(is_array($node['match'] ?? null) ? $node['match'] : [])] as $name) {
            if (is_string($name) && trim($name) !== '') {
                $keys[self::mergeKey($name)] = true;
            }
        }
        $sameParent = null;
        $elsewhere = [];
        foreach ($this->existing as $id => $row) {
            if (isset($this->claimed[$id]) || ! isset($keys[self::mergeKey($row['name'])])) {
                continue;
            }
            // A main category only merges with a main category: articles never sit at level 1, and a main
            // category moved down would take its whole subtree along.
            if (($row['level'] === 1) !== ($level === 1)) {
                continue;
            }
            if ($row['parent_id'] === $parentId) {
                $sameParent ??= $id;
            } else {
                $elsewhere[] = $id;
            }
        }
        if ($sameParent !== null) {
            return $sameParent;
        }
        if (count($elsewhere) !== 1) {
            return null;
        }
        // Never move a category under its own descendant.
        $candidate = $elsewhere[0];
        for ($step = $parentId, $guard = 0; $step !== null && $guard < 50; $step = $this->existing[$step]['parent_id'] ?? null, $guard++) {
            if ($step === $candidate) {
                return null;
            }
        }

        return $candidate;
    }

    /**
     * Gives the existing categories the menu does not know a sort after the menu categories and recomputes their
     * level from their (possibly moved) parent.
     *
     * @param  Undo  $undo
     */
    private function settleOthers(string $tenantId, array &$undo, mixed $now): void
    {
        $levels = [];
        foreach (DB::table('item_categories')->where('tenant_id', $tenantId)->get(['id', 'parent_id', 'level']) as $row) {
            $levels[self::text($row->id)] = ['parent_id' => $row->parent_id === null ? null : self::text($row->parent_id), 'level' => self::number($row->level)];
        }
        $levelOf = static function (string $id) use ($levels): int {
            $level = 0;
            for ($step = $id; $step !== null && $level < 50; $step = $levels[$step]['parent_id'] ?? null) {
                $level++;
            }

            return $level;
        };
        foreach ($this->existing as $id => $row) {
            if (isset($this->claimed[$id])) {
                continue;
            }
            $level = $levelOf($id);
            if ($level > Category::MAX_LEVEL) {
                throw new RuntimeException("Category {$row['name']} would end up deeper than ".Category::MAX_LEVEL.' levels.');
            }
            $sort = $row['sort'] < self::OTHER_SORT ? $row['sort'] + self::OTHER_SORT : $row['sort'];
            if ($level !== $row['level'] || $sort !== $row['sort']) {
                $undo['categories'][] = $row;
                DB::table('item_categories')->where('tenant_id', $tenantId)->where('id', $id)->update(['level' => $level, 'sort' => $sort, 'updated_at' => $now]);
            }
        }
    }

    /**
     * Places the articles without own category at the deepest menu node matching their old webshop category names.
     *
     * @param  list<array<array-key, mixed>>  $roots
     * @param  list<array{node: array<array-key, mixed>, id: string, level: int}>  $nodeCategory
     * @param  Undo  $undo
     * @return array{0: int, 1: int} placed and not placed products (artikelgroep counts once)
     */
    private function placeArticles(string $tenantId, array $roots, array $nodeCategory, array &$undo, mixed $now): array
    {
        // The shop index: comparable name to the deepest node; a hit on a main category means "Overig".
        $index = [];
        foreach ($nodeCategory as $entry) {
            $match = is_array($entry['node']['match'] ?? null) && $entry['node']['match'] !== [] ? $entry['node']['match'] : [self::nameOf($entry['node'])];
            foreach ($match as $name) {
                $key = UnplacedCategories::key(is_string($name) ? $name : '');
                if ($key !== '' && (! isset($index[$key]) || $index[$key]['level'] < $entry['level'])) {
                    $index[$key] = ['id' => $entry['id'], 'level' => $entry['level']];
                }
            }
        }
        unset($roots);

        $names = [];
        $terms = DB::table('shop_article_terms')->where('tenant_id', $tenantId)->whereNotNull('legacy_category_names')->get(['article_id', 'legacy_category_names']);
        foreach ($terms as $term) {
            $decoded = json_decode(self::text($term->legacy_category_names), true);
            $names[self::text($term->article_id)] = is_array($decoded) ? array_values(array_filter($decoded, 'is_string')) : [];
        }

        // Products: loose articles and artikelgroepen without own category; a group also reads its sub-articles' names.
        $products = DB::table('articles')->where('tenant_id', $tenantId)->whereNull('group_id')->whereNull('category_id')->pluck('id')
            ->map(fn (mixed $id): string => self::text($id))->all();
        $subNames = [];
        foreach (DB::table('articles')->where('tenant_id', $tenantId)->whereNotNull('group_id')->get(['id', 'group_id']) as $sub) {
            foreach ($names[self::text($sub->id)] ?? [] as $name) {
                $subNames[self::text($sub->group_id)][] = $name;
            }
        }

        $placed = 0;
        $unplaced = 0;
        $byCategory = [];
        foreach ($products as $productId) {
            $productNames = [...($names[$productId] ?? []), ...($subNames[$productId] ?? [])];
            if ($productNames === []) {
                continue;
            }
            $best = null;
            foreach ($productNames as $name) {
                $hit = $index[UnplacedCategories::key($name)] ?? null;
                if ($hit !== null && ($best === null || $hit['level'] > $best['level'])) {
                    $best = $hit;
                }
            }
            if ($best === null || $best['level'] < Category::MIN_ARTICLE_LEVEL) {
                $unplaced++;

                continue;
            }
            $byCategory[$best['id']][] = $productId;
            $placed++;
        }

        foreach ($byCategory as $categoryId => $productIds) {
            foreach (array_chunk($productIds, 500) as $chunk) {
                $targets = DB::table('articles')->where('tenant_id', $tenantId)->whereNull('category_id')
                    ->where(static fn (Builder $query) => $query->whereIn('id', $chunk)->orWhereIn('group_id', $chunk))
                    ->pluck('id')->map(fn (mixed $id): string => self::text($id))->all();
                DB::table('articles')->where('tenant_id', $tenantId)->whereIn('id', $targets)->update(['category_id' => $categoryId, 'updated_at' => $now]);
                array_push($undo['articles'], ...$targets);
            }
        }

        return [$placed, $unplaced];
    }

    /** @param  array<array-key, mixed>  $node */
    private static function nameOf(array $node): string
    {
        return is_string($node['name'] ?? null) ? mb_substr(trim($node['name']), 0, 120) : '';
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    private static function number(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
