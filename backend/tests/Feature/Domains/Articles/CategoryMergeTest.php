<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Category;
use App\Domains\Webshop\Content\ShopContentItem;
use App\Domains\Webshop\Redirects\ShopRedirects;
use App\Domains\Webshop\ShippingClasses\ShippingClass;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Merging categories into one target category (Melding: TAK-0195): preview, the merge itself, its refusals, rights, the
 * other organisation and the redirect of the old shop address.
 */
final class CategoryMergeTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    private Category $root;

    private Category $target;

    private Category $first;

    private Category $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = $this->make('Unidelta', 1, null);
        $this->target = $this->make('Unidelta tyleenkoppelingen', 2, $this->root);
        $this->first = $this->make('Unidelta knie tyleen koppeling', 2, $this->root);
        $this->second = $this->make('Unidelta t-stuk tyleen koppeling', 2, $this->root);
    }

    private function make(string $name, int $level, ?Category $parent): Category
    {
        $category = new Category;
        $category->forceFill(['name' => $name, 'level' => $level, 'parent_id' => $parent?->id])->save();

        return $category;
    }

    private function article(string $code, Category $category, bool $group = false): string
    {
        return $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => $code, 'name' => "Artikel {$code}", 'category_id' => $category->id]), ...($group ? ['is_group' => true] : [])]));
    }

    /**
     * @return array<string, mixed>
     */
    private function body(?Category $target = null): array
    {
        return ['ids' => [$this->first->id, $this->second->id], 'target_id' => ($target ?? $this->target)->id];
    }

    public function test_guest_401_and_only_beheer_may_merge(): void
    {
        $this->postJson('/api/articles/categories/merge', $this->body())->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('artikelen.bewerken')->create());
        $this->postJson('/api/articles/categories/merge', $this->body())->assertForbidden();
        $this->postJson('/api/articles/categories/merge/preview', $this->body())->assertForbidden();
        $this->assertSame(4, Category::query()->count());
    }

    public function test_preview_counts_and_writes_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('A-1', $this->first);
        $this->article('G-1', $this->second, true);
        $this->make('Knie 90', 3, $this->first);
        $before = Category::query()->count();

        $this->postJson('/api/articles/categories/merge/preview', $this->body())->assertOk()
            ->assertJsonPath('target.name', 'Unidelta tyleenkoppelingen')
            ->assertJsonCount(2, 'removed')
            ->assertJsonPath('moved.0.name', 'Knie 90')
            ->assertJsonPath('groups', 1)
            ->assertJsonPath('articles', 1);
        $this->assertSame($before, Category::query()->count());
        $this->assertSame(1, Article::query()->where('category_id', $this->first->id)->count());
    }

    public function test_merge_moves_articles_and_subcategories_and_deletes_the_merged_categories(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $own = $this->article('A-1', $this->first);
        $groupId = $this->article('G-1', $this->second, true);
        $sub = $this->article('G-1-16', $this->target);
        $this->postJson("/api/articles/{$groupId}/link-items", ['ids' => [$sub], 'attribute_name' => 'Maat', 'values' => [$sub => '16']])->assertOk();
        $already = $this->article('A-2', $this->target);
        $deeper = $this->make('Knie 90', 3, $this->first);
        $this->make('Knie 90 klein', 4, $deeper);

        $this->postJson('/api/articles/categories/merge', $this->body())->assertOk()
            ->assertJsonPath('removed', 2)->assertJsonPath('groups', 1);

        $this->assertNull(Category::query()->find($this->first->id));
        $this->assertNull(Category::query()->find($this->second->id));
        foreach ([$own, $groupId, $sub, $already] as $id) {
            $this->assertSame($this->target->id, Article::query()->findOrFail($id)->category_id);
        }
        $moved = Category::query()->findOrFail($deeper->id);
        $this->assertSame($this->target->id, $moved->parent_id);
        $this->assertSame(3, $moved->level);
        $this->assertSame(4, Category::query()->where('name', 'Knie 90 klein')->firstOrFail()->level);
        $this->assertSame(4, Article::query()->where('category_id', $this->target->id)->count());
        $this->assertSame(0, Article::query()->whereNull('category_id')->count());

        // The catalogue of Indeling no longer lists the merged categories.
        $names = array_column((array) $this->getJson('/api/articles/catalogue')->assertOk()->json('categories'), 'name');
        $this->assertNotContains('Unidelta knie tyleen koppeling', $names);
        $this->assertContains('Unidelta tyleenkoppelingen', $names);
    }

    public function test_refuses_a_target_that_goes_away_or_does_not_fit(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->article('A-1', $this->first);
        $inside = $this->make('Binnen', 3, $this->first);
        $before = Category::query()->count();

        $this->postJson('/api/articles/categories/merge', ['ids' => [$this->first->id, $this->target->id], 'target_id' => $this->target->id])->assertUnprocessable()->assertJsonValidationErrors('target');
        $this->postJson('/api/articles/categories/merge', $this->body($inside))->assertUnprocessable()->assertJsonValidationErrors('target');
        // Articles need level 2 or deeper.
        $this->postJson('/api/articles/categories/merge', ['ids' => [$this->first->id], 'target_id' => $this->root->id])->assertUnprocessable()->assertJsonValidationErrors('target');
        $this->postJson('/api/articles/categories/merge', ['ids' => [(string) Str::uuid7()], 'target_id' => $this->target->id])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->assertSame($before, Category::query()->count());
    }

    public function test_refuses_a_subcategory_that_gets_too_deep_or_has_a_name_under_the_target(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $deepTarget = $this->make('Diep', 5, $this->make('Vier', 4, $this->make('Drie', 3, $this->make('Twee', 2, $this->root))));
        $this->make('Onder knie', 3, $this->first);
        $this->postJson('/api/articles/categories/merge', ['ids' => [$this->first->id], 'target_id' => $deepTarget->id])->assertUnprocessable()->assertJsonValidationErrors('ids');

        $this->make('Onder knie', 3, $this->target);
        $this->postJson('/api/articles/categories/merge', ['ids' => [$this->first->id], 'target_id' => $this->target->id])->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->assertNotNull(Category::query()->find($this->first->id));
    }

    public function test_a_category_of_another_organisation_is_unknown(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        $foreignRoot = new Category;
        $foreignRoot->forceFill(['tenant_id' => $other->id, 'name' => 'Vreemde hoofd', 'level' => 1])->save();
        $foreign = new Category;
        $foreign->forceFill(['tenant_id' => $other->id, 'name' => 'Vreemd', 'level' => 2, 'parent_id' => $foreignRoot->id])->save();

        $this->postJson('/api/articles/categories/merge', ['ids' => [$foreign->id], 'target_id' => $this->target->id])->assertUnprocessable();
        $this->postJson('/api/articles/categories/merge', ['ids' => [$this->first->id], 'target_id' => $foreign->id])->assertUnprocessable();
        $this->assertTrue(Category::query()->withoutGlobalScopes()->whereKey($foreign->id)->exists());
    }

    public function test_the_old_shop_address_of_a_merged_category_redirects_to_the_target(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $node = static fn (string $name, string $slug, array $children = []): array => ['name' => $name, 'slug' => $slug, 'children' => $children];
        $item = new ShopContentItem;
        $item->forceFill(['key' => 'menu', 'published' => ['roots' => [$node('Unidelta', 'unidelta', [
            $node('Unidelta tyleenkoppelingen', 'unidelta-tyleenkoppelingen'),
            $node('Unidelta knie tyleen koppeling', 'unidelta-knie'),
            $node('Unidelta t-stuk tyleen koppeling', 'unidelta-t-stuk'),
        ])]]])->save();

        $this->postJson('/api/articles/categories/merge', $this->body())->assertOk();

        $redirects = app(ShopRedirects::class);
        $this->assertSame('/categorie/unidelta-tyleenkoppelingen/', $redirects->pathFor(ShopRedirects::CATEGORY, 'unidelta-knie'));
        $this->assertSame('/categorie/unidelta-tyleenkoppelingen/', $redirects->pathFor(ShopRedirects::CATEGORY, 'unidelta-t-stuk'));
        $this->assertNull($redirects->pathFor(ShopRedirects::CATEGORY, 'unidelta-tyleenkoppelingen'));
    }

    public function test_the_preview_counts_the_installation_time_and_shipping_class_that_are_lost(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $class = new ShippingClass;
        $class->forceFill(['name' => 'Europallet'])->save();
        $this->first->forceFill(['install_minutes_hundredths' => 1500, 'shipping_class_id' => $class->id, 'price_factor' => '2.0000'])->save();

        $this->postJson('/api/articles/categories/merge/preview', $this->body())->assertOk()->assertJsonPath('rules', 3);
    }
}
