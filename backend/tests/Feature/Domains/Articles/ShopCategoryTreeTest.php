<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Category;
use App\Domains\Articles\ShopCategoryTree;
use App\Support\Tenancy\Tenancy;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * The webshop menu as own categories in five levels, merged with the admin's categories, and the articles placed
 * where the shop shows them (Melding: TAK-0140). Also runs the migration down and up on old data shapes.
 */
final class ShopCategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    private string $tenantId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenantId = app(Tenancy::class)->id();
    }

    public function test_builds_the_menu_tree_merges_and_places_articles(): void
    {
        $old = $this->oldShape();
        $tree = new ShopCategoryTree;
        $this->assertTrue($tree->applies($this->tenantId));

        $before = $this->snapshot();
        $result = $tree->apply($this->tenantId, $this->menu());

        // Merged: the admin's categories keep their id, get the menu name and move under the menu parent.
        $this->assertSame([null, 1, 'Beregening'], $this->place($old['beregening']));
        $this->assertSame([$old['beregening'], 2, 'Beregeningscomputers & regensensors'], $this->place($old['computers']));
        $this->assertSame([null, 1, 'Leidingen & toebehoren'], $this->place($old['leidingen']));
        $this->assertSame([$old['leidingen'], 2, 'PVC drukbuizen & fittingen'], $this->place($old['pvc']));
        $this->assertSame([$old['pomp'], 2, 'Pomp besturing'], $this->place($old['pompbesturing']));
        // The article in a merged category stays there.
        $this->assertSame($old['computers'], $this->categoryOf($old['computer_article']));
        // The admin's own main category the menu does not know stays, after the menu.
        $overig = $this->row($old['overig']);
        $this->assertNull($overig['parent_id']);
        $this->assertGreaterThan(1000, $overig['sort']);
        // No duplicates.
        $this->assertSame(0, DB::table('item_categories')->where('name', 'Beregeningscomputers & regensensor')->count());
        $this->assertSame(1, DB::table('item_categories')->whereRaw('lower(name) = ?', ['pvc drukbuizen & fittingen'])->count());

        // Five levels deep, in the menu order.
        $ebara = $this->idByPath(['Pomp en techniek', 'Bronpompen', 'Complete bronpompen', '4″ Bronpompen compleet', 'Ebara 4″ complete bronpompen']);
        $this->assertSame(5, $this->row($ebara)['level']);
        $roots = DB::table('item_categories')->whereNull('parent_id')->orderBy('sort')->pluck('name')->all();
        $this->assertSame(['Beregening', 'Elektra', 'Leidingen & toebehoren', 'Pomp en techniek', 'Overig'], $roots);
        $this->assertSame(0, DB::table('item_categories')->where('name', 'Beregening oud')->count(), 'hidden menu nodes are left out');

        // Articles: the deepest match; an artikelgroep through the names of its sub-articles; subs follow the group.
        $this->assertSame($ebara, $this->categoryOf($old['ebara']));
        $tyleen = $this->idByPath(['Leidingen & toebehoren', 'Tyleen & koppelingen', 'Tyleen koppelingen']);
        $this->assertSame($tyleen, $this->categoryOf($old['group']));
        $this->assertSame($tyleen, $this->categoryOf($old['sub']));
        // Overig (only a main category) and unknown names stay without category; an own choice is kept.
        $this->assertNull($this->categoryOf($old['elektra_only']));
        $this->assertNull($this->categoryOf($old['unknown']));
        $this->assertSame($old['pvc'], $this->categoryOf($old['own_choice']));
        $this->assertSame(2, $result['placed']);
        $this->assertSame(2, $result['unplaced']);

        // Undo puts back exactly what was there.
        $tree->undo($this->tenantId, $result['undo']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_migration_runs_down_and_up_on_the_old_shape(): void
    {
        $old = $this->oldShape();
        $before = $this->snapshot();
        $migration = require database_path('migrations/0640_build_category_tree_from_webshop_menu.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));

        // Back to the three-level schema, then forward again: the tree is built from the default menu.
        $migration->down();
        $this->assertSame($before, $this->snapshot());
        $migration->up();
        $this->assertSame(1, DB::table('category_tree_imports')->count());
        $this->assertSame(5, Category::query()->max('level'));
        $this->assertNotNull($this->categoryOf($old['ebara']));

        // Down undoes the import exactly; up again leaves the schema as the other tests expect.
        $migration->down();
        $this->assertSame($before, $this->snapshot());
        $migration->up();
    }

    public function test_never_turns_a_category_with_articles_into_a_main_category(): void
    {
        $main = $this->category('Eigen hoofdgroep', null, 1);
        $second = $this->category('Elektra', $main, 1);
        $article = $this->article('EL-2', $second, ['Elektra']);

        (new ShopCategoryTree)->apply($this->tenantId, $this->menu());

        // The menu root Elektra is a new main category; the admin's second level keeps its place and article.
        $this->assertSame([$main, 2, 'Elektra'], $this->place($second));
        $this->assertSame($second, $this->categoryOf($article));
        $this->assertSame(1, DB::table('item_categories')->whereNull('parent_id')->where('name', 'Elektra')->count());
    }

    public function test_leaves_organisations_without_webshop_alone(): void
    {
        $other = Tenant::query()->create(['name' => 'Zonder webshop']);
        $this->assertFalse((new ShopCategoryTree)->applies($other->id));
    }

    public function test_merge_key_ignores_case_spaces_ampersand_and_plural(): void
    {
        $this->assertSame(ShopCategoryTree::mergeKey('Pomp besturing'), ShopCategoryTree::mergeKey('Pompbesturing'));
        $this->assertSame(ShopCategoryTree::mergeKey('PVC drukbuizen & fittingen'), ShopCategoryTree::mergeKey('PVC drukbuizen en fittingen'));
        $this->assertSame(ShopCategoryTree::mergeKey('Beregeningscomputers & regensensors'), ShopCategoryTree::mergeKey('beregeningscomputers & regensensor'));
        $this->assertNotSame(ShopCategoryTree::mergeKey('Bronpompen'), ShopCategoryTree::mergeKey('Bronkoppen'));
    }

    /**
     * The categories and articles as the admin left them before TAK-0140 (production on 16 December).
     *
     * @return array<string, string>
     */
    private function oldShape(): array
    {
        $ids = [
            'beregening' => $this->category('Beregening', null, 1),
            'elektra' => $this->category('Elektra', null, 2),
            'pomp' => $this->category('Pomp en techniek', null, 3),
            'leidingen' => $this->category('Leidingen en toebehoren', null, 4),
            'overig' => $this->category('Overig', null, 5),
        ];
        $ids['computers'] = $this->category('Beregeningscomputers & regensensor', $ids['overig'], 1);
        $ids['pvc'] = $this->category('PVC drukbuizen en fittingen', $ids['overig'], 2);
        $ids['pompbesturing'] = $this->category('Pompbesturing', $ids['overig'], 3);

        $ids['computer_article'] = $this->article('BC-1', $ids['computers']);
        $ids['ebara'] = $this->article('EB-4', null, ['Pomp en techniek', 'Bronpompen', 'Ebara 4″ complete bronpompen']);
        $ids['group'] = $this->article('TYL', null, null, isGroup: true);
        $ids['sub'] = $this->article('TYL-20', null, ['Tyleen koppelingen', 'Tyleen & koppelingen'], groupId: $ids['group']);
        $ids['elektra_only'] = $this->article('EL-1', null, ['Elektra']);
        $ids['unknown'] = $this->article('XX-1', null, ['Iets anders']);
        $ids['own_choice'] = $this->article('PVC-1', $ids['pvc'], ['Ebara 4″ complete bronpompen']);

        return $ids;
    }

    private function category(string $name, ?string $parentId, int $sort): string
    {
        $id = (string) Str::uuid7();
        DB::table('item_categories')->insert([
            'id' => $id, 'tenant_id' => $this->tenantId, 'parent_id' => $parentId, 'level' => $parentId === null ? 1 : 2,
            'name' => $name, 'sort' => $sort, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /** @param  list<string>|null  $shopNames */
    private function article(string $code, ?string $categoryId, ?array $shopNames = null, bool $isGroup = false, ?string $groupId = null): string
    {
        $id = (string) Str::uuid7();
        DB::table('articles')->insert([
            'id' => $id, 'tenant_id' => $this->tenantId, 'code' => $code, 'name' => 'Artikel '.$code, 'category_id' => $categoryId,
            'is_group' => $isGroup, 'group_id' => $groupId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($shopNames !== null) {
            DB::table('shop_article_terms')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->tenantId, 'article_id' => $id, 'published' => true,
                'legacy_category_names' => json_encode($shopNames, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $id;
    }

    /** @return list<array<array-key, mixed>> */
    private function menu(): array
    {
        return (new ShopCategoryTree)->menuRoots($this->tenantId);
    }

    /** @return array{0: string|null, 1: int, 2: string} */
    private function place(string $id): array
    {
        $row = $this->row($id);

        return [$row['parent_id'], $row['level'], $row['name']];
    }

    /** @return array{parent_id: string|null, level: int, name: string, sort: int} */
    private function row(string $id): array
    {
        $category = Category::query()->findOrFail($id);

        return ['parent_id' => $category->parent_id, 'level' => $category->level, 'name' => $category->name, 'sort' => $category->sort];
    }

    private function categoryOf(string $articleId): ?string
    {
        $value = DB::table('articles')->where('id', $articleId)->value('category_id');

        return is_string($value) ? $value : null;
    }

    /** @param  list<string>  $path */
    private function idByPath(array $path): string
    {
        $parentId = null;
        foreach ($path as $name) {
            $id = DB::table('item_categories')->where('parent_id', $parentId)->where('name', $name)->value('id');
            $this->assertIsString($id, 'missing category '.$name);
            $parentId = $id;
        }
        $this->assertNotNull($parentId);

        return $parentId;
    }

    /** @return array{categories: list<string>, articles: list<string>} */
    private function snapshot(): array
    {
        $categories = DB::table('item_categories')->orderBy('id')->get(['id', 'parent_id', 'level', 'name', 'sort', 'archived_at'])
            ->map(fn (object $row): string => json_encode($row, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))->all();
        $articles = DB::table('articles')->orderBy('id')->get(['id', 'category_id'])
            ->map(fn (object $row): string => json_encode($row, JSON_THROW_ON_ERROR))->all();

        return ['categories' => array_values($categories), 'articles' => array_values($articles)];
    }
}
