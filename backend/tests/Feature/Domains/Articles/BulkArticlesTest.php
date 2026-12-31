<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Webshop\ShippingClasses\ShippingClasses;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Bulk archive, restore and set on a selection of articles (Melding: TAK-0009, TAK-0014).
 */
final class BulkArticlesTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /**
     * Ids of the sub-articles of a group (the sub-item route answers with the group).
     *
     * @return list<string>
     */
    private function subIdsOf(string $groupId): array
    {
        $ids = [];
        foreach (Article::query()->where('group_id', $groupId)->orderBy('id')->get(['id']) as $sub) {
            $ids[] = $sub->id;
        }

        return $ids;
    }

    public function test_guest_401_and_without_right_403(): void
    {
        $body = ['action' => 'archive', 'ids' => [(string) Str::uuid7()]];

        $this->postJson('/api/articles/bulk', $body)->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson('/api/articles/bulk', $body)->assertForbidden();
    }

    public function test_archive_and_restore_a_selection(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-2'])));

        $this->postJson('/api/articles/bulk', ['action' => 'archive', 'ids' => [$first, $second]])
            ->assertOk()->assertJsonPath('done', 2)->assertJsonPath('blocked', []);
        $this->assertSame(2, Article::query()->whereNotNull('archived_at')->count());

        $this->postJson('/api/articles/bulk', ['action' => 'restore', 'ids' => [$first, $second]])->assertOk()->assertJsonPath('done', 2);
        $this->assertSame(0, Article::query()->whereNotNull('archived_at')->count());
    }

    public function test_a_group_is_archived_only_when_no_sub_article_stays_active(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Kleur', 'values' => ['rood', 'blauw']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Kleur' => 'rood'], 'code' => 'GRP-R'])->assertSuccessful();
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Kleur' => 'blauw'], 'code' => 'GRP-B'])->assertSuccessful();
        [$red, $blue] = $this->subIdsOf($group);

        $this->postJson('/api/articles/bulk', ['action' => 'archive', 'ids' => [$group, $red]])
            ->assertOk()->assertJsonPath('done', 1)->assertJsonPath('blocked.0.id', $group);
        $this->assertNull(Article::query()->findOrFail($group)->archived_at);
        $this->assertNotNull(Article::query()->findOrFail($red)->archived_at);

        $this->postJson('/api/articles/bulk', ['action' => 'archive', 'ids' => [$group, $blue]])->assertOk()->assertJsonPath('done', 2);
        $this->assertNotNull(Article::query()->findOrFail($group)->archived_at);
    }

    /** Melding: TAK-0459. A second archive time on the group would leave its sub-articles archived after a restore. */
    public function test_an_archived_group_keeps_its_archive_time_and_comes_back_with_its_sub_articles(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Kleur', 'values' => ['rood']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Kleur' => 'rood'], 'code' => 'GRP-R'])->assertSuccessful();
        $other = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $archive = ['action' => 'archive', 'ids' => [$group, $other]];
        $this->postJson("/api/articles/{$group}/archive")->assertOk();
        $first = Article::query()->findOrFail($group)->archived_at;

        $this->travel(5)->minutes();
        $this->postJson('/api/articles/bulk', [...$archive, 'preview' => true])->assertOk()->assertJsonPath('changing', 1);
        $this->postJson('/api/articles/bulk', $archive)->assertOk()->assertJsonPath('done', 1)->assertJsonPath('blocked', []);
        // From a screen that still shows the group as active.
        $this->postJson("/api/articles/{$group}/archive")->assertOk()->assertJsonPath('archived', true);
        $this->assertEquals($first, Article::query()->findOrFail($group)->archived_at);
        $this->assertNotNull(Article::query()->findOrFail($other)->archived_at);

        $this->postJson("/api/articles/{$group}/restore")->assertOk();
        $this->assertSame(0, Article::query()->where('group_id', $group)->whereNotNull('archived_at')->count());
    }

    public function test_a_sub_article_is_not_restored_under_an_archived_group(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Kleur', 'values' => ['rood']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Kleur' => 'rood'], 'code' => 'GRP-R'])->assertSuccessful();
        [$red] = $this->subIdsOf($group);
        $this->postJson('/api/articles/bulk', ['action' => 'archive', 'ids' => [$group, $red]])->assertOk();

        $this->postJson('/api/articles/bulk', ['action' => 'restore', 'ids' => [$red]])
            ->assertOk()->assertJsonPath('done', 0)->assertJsonPath('blocked.0.id', $red);
        $this->assertNotNull(Article::query()->findOrFail($red)->archived_at);
    }

    public function test_set_category_unit_and_stock_kept_with_group_following(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $category = $this->category();
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Kleur', 'values' => ['rood']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Kleur' => 'rood'], 'code' => 'GRP-R'])->assertSuccessful();
        [$sub] = $this->subIdsOf($group);

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article, $group, $sub], 'category_id' => $category->id, 'stock_managed' => false])
            ->assertOk()->assertJsonPath('done', 1)->assertJsonCount(2, 'blocked');
        $this->assertSame($category->id, Article::query()->findOrFail($article)->category_id);
        $this->assertFalse((bool) Article::query()->findOrFail($article)->stock_managed);

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$group], 'category_id' => $category->id])->assertOk()->assertJsonPath('done', 1);
        $this->assertSame($category->id, Article::query()->findOrFail($sub)->category_id);
    }

    public function test_set_needs_a_field_and_a_valid_category(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article]])->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article], 'category_id' => (string) Str::uuid7()])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article], 'unit' => 'bestaatniet'])->assertUnprocessable()->assertJsonValidationErrors('unit');
    }

    public function test_an_unknown_id_is_reported_and_nothing_else_is_harmed(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));
        $unknown = (string) Str::uuid7();

        $this->postJson('/api/articles/bulk', ['action' => 'archive', 'ids' => [$article, $unknown]])
            ->assertOk()->assertJsonPath('done', 1)->assertJsonPath('blocked.0.id', $unknown);
    }

    public function test_a_group_never_gets_supplier_delivers_in_bulk(): void
    {
        // Melding: TAK-0145. The article form never sets it on a group; the bulk edit must not either.
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Kleur', 'values' => ['rood']]]]));

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article, $group], 'supplier_delivers' => true])
            ->assertOk()->assertJsonPath('done', 1)->assertJsonPath('blocked.0.id', $group);
        $this->assertTrue((bool) Article::query()->findOrFail($article)->supplier_delivers);
        $this->assertFalse((bool) Article::query()->findOrFail($group)->supplier_delivers);
        // Switching it off may include a group: nothing to refuse.
        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article, $group], 'supplier_delivers' => false])->assertOk()->assertJsonPath('done', 2);
    }

    public function test_set_stock_status_dropship_brand_and_offer_in_one_go(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-2'])));

        $this->postJson('/api/articles/bulk', [
            'action' => 'set', 'ids' => [$first, $second], 'stock_display' => 'nalevering', 'stock_display_days' => 5, 'stock_display_days_min' => 3,
            'supplier_delivers' => true, 'brand' => 'Rain Bird', 'promo' => ['percent' => -15, 'from' => '2026-12-20', 'until' => '2026-12-31'],
        ])->assertOk()->assertJsonPath('done', 2);

        $article = Article::query()->findOrFail($first);
        $this->assertSame('nalevering', $article->stock_display);
        $this->assertSame(3, $article->stock_display_days_min);
        $this->assertSame(5, $article->stock_display_days);
        $this->assertTrue($article->supplier_delivers);
        $terms = ShopArticleTerms::query()->where('article_id', $second)->firstOrFail();
        $this->assertSame('Rain Bird', $terms->brand);
        $this->assertSame('pct', $terms->promo_kind);
        $this->assertSame(-1500, $terms->promo_value);
        $this->assertFalse($terms->published);

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$first], 'brand_clear' => true, 'promo_clear' => true])->assertOk();
        $cleared = ShopArticleTerms::query()->where('article_id', $first)->firstOrFail();
        $this->assertNull($cleared->brand);
        $this->assertNull($cleared->promo_kind);
        $this->assertSame('Rain Bird', ShopArticleTerms::query()->where('article_id', $second)->firstOrFail()->brand);
    }

    public function test_stock_status_nalevering_needs_days(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput()));

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article], 'stock_display' => 'nalevering'])->assertUnprocessable()->assertJsonValidationErrors('stock_display_days');
    }

    public function test_preview_shows_old_and_new_and_writes_nothing(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article], 'supplier_delivers' => true, 'brand' => 'Hunter', 'preview' => true])
            ->assertOk()->assertJsonPath('changing', 1)->assertJsonPath('rows.0.code', 'A-1')
            ->assertJsonPath('rows.0.fields.0.field', 'supplier_delivers')->assertJsonPath('rows.0.fields.0.after', true)
            ->assertJsonPath('rows.0.fields.1.field', 'brand')->assertJsonPath('rows.0.fields.1.before', null)->assertJsonPath('rows.0.fields.1.after', 'Hunter');
        $this->assertFalse(Article::query()->findOrFail($article)->supplier_delivers);
        $this->assertSame(0, ShopArticleTerms::query()->count());
    }

    public function test_the_shipping_class_is_set_and_cleared_in_bulk(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $classes = array_column(app(ShippingClasses::class)->all(), 'id', 'name');
        $first = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));
        $second = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-2'])));

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$first, $second], 'shipping_class_id' => $classes['Europallet'], 'preview' => true])
            ->assertOk()->assertJsonPath('changing', 2)->assertJsonPath('rows.0.fields.0.field', 'shipping_class_id')->assertJsonPath('rows.0.fields.0.after', $classes['Europallet']);
        $this->assertNull(Article::query()->findOrFail($first)->getAttribute('shipping_class_id'));

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$first, $second], 'shipping_class_id' => $classes['Europallet']])->assertOk()->assertJsonPath('done', 2);
        $this->assertSame($classes['Europallet'], Article::query()->findOrFail($first)->getAttribute('shipping_class_id'));
        $this->assertSame($classes['Europallet'], Article::query()->findOrFail($second)->getAttribute('shipping_class_id'));

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$first], 'shipping_class_clear' => true])->assertOk()->assertJsonPath('done', 1);
        $this->assertNull(Article::query()->findOrFail($first)->getAttribute('shipping_class_id'));
        $this->assertFalse(Article::query()->findOrFail($first)->shipping_class_auto);
        $this->assertSame($classes['Europallet'], Article::query()->findOrFail($second)->getAttribute('shipping_class_id'));

        // TAK-0153: back to automatic (from weight and measures).
        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$first, $second], 'shipping_class_auto' => true])->assertOk()->assertJsonPath('done', 2);
        $this->assertNull(Article::query()->findOrFail($second)->getAttribute('shipping_class_id'));
        $this->assertTrue(Article::query()->findOrFail($first)->shipping_class_auto);
    }

    public function test_an_unknown_shipping_class_is_refused(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1'])));

        $this->postJson('/api/articles/bulk', ['action' => 'set', 'ids' => [$article], 'shipping_class_id' => (string) Str::uuid7()])
            ->assertUnprocessable()->assertJsonValidationErrors('shipping_class_id');
    }

    public function test_a_group_stays_when_a_selected_sub_article_is_refused_because_it_is_a_part(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'GRP']), 'is_group' => true, 'options' => [['name' => 'Kleur', 'values' => ['rood']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Kleur' => 'rood'], 'code' => 'GRP-R'])->assertSuccessful();
        [$red] = $this->subIdsOf($group);
        $this->postJson('/api/articles', $this->articleInput(['code' => 'SET-1', 'components' => [['article_id' => $red, 'quantity' => '1']]]))->assertCreated();

        $this->postJson('/api/articles/bulk', ['action' => 'archive', 'ids' => [$group, $red]])
            ->assertOk()->assertJsonPath('done', 0)->assertJsonCount(2, 'blocked');
        $this->assertNull(Article::query()->findOrFail($group)->archived_at);
        $this->assertNull(Article::query()->findOrFail($red)->archived_at);
    }
}
