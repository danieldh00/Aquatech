<?php

namespace App\Domains\Articles\Categories;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Category;
use App\Domains\Articles\ShopCategoryTree;
use App\Domains\Webshop\Redirects\ShopRedirects;
use App\Support\Tenancy\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Merges categories into one target category (Melding: TAK-0195). The articles (main products and sub-articles) of the
 * merged categories get the target category; subcategories of a merged category move under the target; the merged
 * categories are deleted. The webshop menu follows by itself (an empty menu category is not shown), and the old shop
 * address of a merged category redirects to the target's page.
 *
 * Rules that hang on a merged category (price factor, discounts, freight, specifications) go with it: the target keeps
 * its own. `plan` checks everything and counts what moves, without writing; `apply` does it in one transaction.
 *
 * @phpstan-type Plan array{
 *     target: Category,
 *     removed: list<Category>,
 *     moved: list<array{category: Category, level: int}>,
 *     groups: int,
 *     articles: int,
 *     rules: int,
 * }
 */
final class CategoryMerge
{
    /** Tables with rules per category; a row goes away with its category (foreign key on delete cascade). */
    private const array RULE_TABLES = [
        'category_spec_attributes', 'price_group_rules', 'customer_price_agreements', 'shop_category_discounts',
        'supplier_discount_rules', 'freight_rules',
    ];

    /** Rules that stand on the category itself and go away with it. */
    private const array OWN_RULES = ['price_factor', 'install_minutes_hundredths', 'shipping_class_id'];

    public function __construct(private readonly Tenancy $tenancy, private readonly ShopRedirects $redirects) {}

    /**
     * Checks the merge and counts what it does.
     *
     * @param  list<string>  $ids  The categories that disappear.
     * @param  string  $targetId  The category that stays.
     * @return Plan
     *
     * @throws ValidationException When the merge is not allowed.
     */
    public function plan(array $ids, string $targetId): array
    {
        $byId = [];
        $children = [];
        foreach (Category::query()->orderBy('level')->orderBy('sort')->orderBy('name')->get() as $category) {
            $byId[$category->id] = $category;
            $children[$category->parent_id ?? ''][] = $category->id;
        }
        $target = $byId[$targetId] ?? null;
        if ($target === null || in_array($targetId, $ids, true)) {
            throw self::refuse('target', 'category_merge_target');
        }
        $removed = [];
        foreach ($ids as $id) {
            if (! isset($byId[$id])) {
                throw self::refuse('ids', 'category_merge_unknown');
            }
            $removed[$id] = $byId[$id];
        }
        // The target may not be (inside) one of the merged categories: it would disappear with them.
        for ($current = $target; $current !== null; $current = $current->parent_id === null ? null : ($byId[$current->parent_id] ?? null)) {
            if (isset($removed[$current->id])) {
                throw self::refuse('target', 'category_merge_inside');
            }
        }
        if ($target->archived_at !== null) {
            throw self::refuse('target', 'category_merge_archived');
        }

        // The categories that stay but lose their parent: they move under the target, with everything below them.
        $moved = [];
        $taken = [];
        foreach ($children[$target->id] ?? [] as $childId) {
            $taken[mb_strtolower($byId[$childId]->name)] = true;
        }
        foreach ($removed as $category) {
            foreach ($children[$category->id] ?? [] as $childId) {
                if (isset($removed[$childId])) {
                    continue;
                }
                $child = $byId[$childId];
                $level = $target->level + 1;
                if ($level + self::height($child, $children, $byId) > Category::MAX_LEVEL) {
                    throw self::refuse('ids', 'category_merge_too_deep', ['name' => $child->name]);
                }
                if (isset($taken[mb_strtolower($child->name)])) {
                    throw self::refuse('ids', 'category_merge_name_taken', ['name' => $child->name]);
                }
                $taken[mb_strtolower($child->name)] = true;
                $moved[] = ['category' => $child, 'level' => $level];
            }
        }

        $articleIds = array_keys($removed);
        $tenantId = $this->tenancy->id();
        $groups = Article::query()->whereIn('category_id', $articleIds)->where('is_group', true)->count();
        $articles = Article::query()->whereIn('category_id', $articleIds)->where('is_group', false)->count();
        if ($groups + $articles > 0 && $target->level < Category::MIN_ARTICLE_LEVEL) {
            throw self::refuse('target', 'category_merge_target_level');
        }
        $rules = 0;
        foreach (self::RULE_TABLES as $table) {
            $rules += DB::table($table)->where('tenant_id', $tenantId)->whereIn('category_id', $articleIds)->count();
        }
        foreach ($removed as $category) {
            $rules += $category->pump_curve ? 1 : 0;
            foreach (self::OWN_RULES as $field) {
                $rules += $category->getAttribute($field) === null ? 0 : 1;
            }
        }

        return ['target' => $target, 'removed' => array_values($removed), 'moved' => $moved, 'groups' => $groups, 'articles' => $articles, 'rules' => $rules];
    }

    /**
     * Merges: articles to the target, subcategories under it, merged categories deleted, old shop addresses redirected.
     *
     * @param  Plan  $plan  From `plan`.
     */
    public function apply(array $plan): void
    {
        $target = $plan['target'];
        $removedIds = array_map(static fn (Category $category): string => $category->id, $plan['removed']);
        // Read before the categories go: the menu nodes are matched by name.
        $nodes = $this->redirects->menuNodes();
        $targetNode = $this->nodeOf($target, $nodes);

        DB::transaction(function () use ($plan, $target, $removedIds, $nodes, $targetNode): void {
            Article::query()->whereIn('category_id', $removedIds)->update(['category_id' => $target->id, 'updated_at' => now()]);
            $this->moveChildren($plan['moved'], $target);
            // Deepest first: a merged category below another merged one goes before its parent.
            $levels = $plan['removed'];
            usort($levels, static fn (Category $left, Category $right): int => $right->level <=> $left->level);
            foreach ($levels as $category) {
                $category->delete();
            }
            if ($targetNode === null) {
                return;
            }
            foreach ($plan['removed'] as $category) {
                $node = $nodes[ShopCategoryTree::mergeKey($category->name)] ?? null;
                if ($node !== null && $node['slug'] !== $targetNode['slug']) {
                    $this->redirects->add($node['kind'], $node['slug'], $targetNode['kind'], $targetNode['slug']);
                }
            }
        });
    }

    /**
     * The menu node the shop shows a category under: its own, else the one of the nearest category above it that has one.
     *
     * @param  array<string, array{slug: string, kind: string}>  $nodes
     * @return array{slug: string, kind: string}|null
     */
    private function nodeOf(Category $category, array $nodes): ?array
    {
        for ($current = $category, $depth = 0; $current !== null && $depth < Category::MAX_LEVEL; $depth++) {
            $node = $nodes[ShopCategoryTree::mergeKey($current->name)] ?? null;
            if ($node !== null) {
                return $node;
            }
            $current = $current->parent_id === null ? null : Category::query()->find($current->parent_id);
        }

        return null;
    }

    /**
     * Puts the subcategories of merged categories under the target, after its own subcategories, and shifts the levels
     * of everything below them.
     *
     * @param  list<array{category: Category, level: int}>  $moved
     */
    private function moveChildren(array $moved, Category $target): void
    {
        $sort = Category::query()->where('parent_id', $target->id)->max('sort');
        $sort = is_numeric($sort) ? (int) $sort : 0;
        foreach ($moved as ['category' => $child, 'level' => $level]) {
            $shift = $level - $child->level;
            $child->forceFill(['parent_id' => $target->id, 'level' => $level, 'sort' => $sort += 10])->save();
            if ($shift !== 0) {
                $this->shiftBelow($child, $shift);
            }
        }
    }

    /** Changes the level of every category below this one by `$shift`. */
    private function shiftBelow(Category $parent, int $shift): void
    {
        foreach (Category::query()->where('parent_id', $parent->id)->get() as $child) {
            $child->forceFill(['level' => $child->level + $shift])->save();
            $this->shiftBelow($child, $shift);
        }
    }

    /**
     * The number of levels below a category (0 for one without subcategories).
     *
     * @param  array<string, list<string>>  $children
     * @param  array<string, Category>  $byId
     */
    private static function height(Category $category, array $children, array $byId): int
    {
        $height = 0;
        foreach ($children[$category->id] ?? [] as $childId) {
            $height = max($height, 1 + self::height($byId[$childId], $children, $byId));
        }

        return $height;
    }

    /**
     * @param  array<string, string|int>  $replace
     */
    private static function refuse(string $field, string $key, array $replace = []): ValidationException
    {
        return ValidationException::withMessages([$field => [ArticleText::get($key, $replace)]]);
    }
}
