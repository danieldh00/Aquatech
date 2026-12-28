<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticlePackaging;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Kopiëren" of a sub-article (Melding: TAK-0137): a new value, name, code and prices; everything that describes the
 * article comes along, nothing that belongs to the original.
 */
final class CopySubItemTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /** @return array{group: string, sub: string} */
    private function groupWithSub(): array
    {
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'VERLOOP', 'name' => 'PE verloop']), 'is_group' => true, 'options' => [['name' => 'Maat', 'values' => ['20 x 20']]]]));
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '20 x 20'], 'code' => 'V-20', 'cost_price_cents' => 100, 'sale_price_cents' => 300])->assertCreated();
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '25 x 25'], 'code' => 'V-25', 'cost_price_cents' => 150, 'sale_price_cents' => 400])->assertCreated();
        $this->postJson("/api/articles/{$group}/sub-items", ['values' => ['Maat' => '32 x 32'], 'code' => 'V-32', 'cost_price_cents' => 200, 'sale_price_cents' => 500])->assertCreated();
        $sub = Article::query()->where('code', 'V-20')->firstOrFail();

        return ['group' => $group, 'sub' => $sub->id];
    }

    public function test_a_copy_takes_over_the_description_and_not_the_stock_data_and_stands_below_the_original(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        ['group' => $group, 'sub' => $sub] = $this->groupWithSub();
        $original = Article::query()->findOrFail($sub);
        $original->forceFill(['ean' => '4006381333931', 'description' => 'Tekst', 'weight_grams' => 120, 'business_price_cents' => 250])->save();
        $link = new ArticleSupplier;
        $link->forceFill(['article_id' => $sub, 'supplier_id' => $this->supplier()->id, 'supplier_sku' => 'LEV-20', 'cost_price_cents' => 90, 'preferred' => true])->save();
        $packaging = new ArticlePackaging;
        $packaging->forceFill(['article_id' => $sub, 'code' => 'DOOS', 'name' => 'Doos', 'factor' => 12, 'audience' => 'iedereen', 'sale_price_cents' => 3000, 'ean' => '4006381333948'])->save();
        $terms = new ShopArticleTerms;
        $terms->forceFill(['article_id' => $sub, 'published' => true, 'pack_size' => 2, 'promo_kind' => 'pct', 'promo_value' => -10])->save();

        $this->postJson("/api/articles/{$sub}/copy", ['values' => ['Maat' => '63 x 63'], 'code' => 'V-63', 'name' => 'PE verloop 63 x 63', 'cost_price_cents' => 500, 'sale_price_cents' => 900])
            ->assertCreated()
            ->assertJsonPath('code', 'V-63')
            ->assertJsonPath('name', 'PE verloop 63 x 63')
            ->assertJsonPath('sale_price_cents', 900);

        $copy = Article::query()->where('code', 'V-63')->firstOrFail();
        $this->assertSame($group, $copy->group_id);
        $this->assertSame(['Maat' => '63 x 63'], $copy->sub_values);
        $this->assertSame('Tekst', $copy->description);
        $this->assertSame(120, $copy->weight_grams);
        $this->assertNull($copy->ean);
        $this->assertNull($copy->business_price_cents);
        $this->assertSame($original->category_id, $copy->category_id);

        $supplier = ArticleSupplier::query()->where('article_id', $copy->id)->firstOrFail();
        $this->assertSame('', $supplier->supplier_sku);
        $this->assertNull($supplier->cost_price_cents);
        $this->assertTrue($supplier->preferred);
        $box = ArticlePackaging::query()->where('article_id', $copy->id)->firstOrFail();
        $this->assertSame(12, $box->factor);
        $this->assertNull($box->sale_price_cents);
        $this->assertNull($box->ean);
        $newTerms = ShopArticleTerms::query()->where('article_id', $copy->id)->firstOrFail();
        $this->assertTrue($newTerms->published);
        $this->assertSame(2, $newTerms->pack_size);
        $this->assertNull($newTerms->promo_kind);
        // The original keeps everything, the group learned the new value.
        $this->assertSame('4006381333931', $original->refresh()->ean);
        $this->assertContains('63 x 63', Article::query()->findOrFail($group)->options[0]['values']);

        // Directly below the original: V-20, V-63, V-25, V-32.
        $subItems = $this->getJson("/api/articles/{$group}")->json('sub_items');
        $this->assertIsArray($subItems);
        $this->assertSame(['V-20', 'V-63', 'V-25', 'V-32'], array_column($subItems, 'code'));
    }

    public function test_a_copy_needs_its_own_unique_code_and_value_and_only_works_on_a_sub_article(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        ['group' => $group, 'sub' => $sub] = $this->groupWithSub();

        $this->postJson("/api/articles/{$sub}/copy", ['values' => ['Maat' => '63 x 63'], 'cost_price_cents' => 500])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson("/api/articles/{$sub}/copy", ['values' => ['Maat' => '63 x 63'], 'code' => 'V-25'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson("/api/articles/{$sub}/copy", ['values' => ['Maat' => '25 x 25'], 'code' => 'V-NEW'])
            ->assertUnprocessable()->assertJsonValidationErrors('values.Maat');
        $this->postJson("/api/articles/{$group}/copy", ['values' => ['Maat' => '63 x 63'], 'code' => 'V-NEW'])
            ->assertUnprocessable()->assertJsonValidationErrors('article');
        $this->assertSame(0, Article::query()->where('code', 'V-NEW')->count());
    }

    public function test_a_viewer_cannot_copy(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        ['sub' => $sub] = $this->groupWithSub();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson("/api/articles/{$sub}/copy", ['values' => ['Maat' => '63 x 63'], 'code' => 'V-NEW'])->assertForbidden();
    }

    public function test_a_copy_does_not_take_the_inbound_transport_of_the_original_into_its_price(): void
    {
        // Melding: TAK-0525 (D-165).
        $this->actingAs(User::factory()->admin()->create());
        ['sub' => $sub] = $this->groupWithSub();
        Article::query()->findOrFail($sub)->forceFill(['transport_cost_cents' => 300, 'price_mode' => 'factor', 'price_factor' => 1.5, 'price_proposal_dismissed_cents' => 3000])->save();

        $this->postJson("/api/articles/{$sub}/copy", ['values' => ['Maat' => '63 x 63'], 'code' => 'V-63', 'cost_price_cents' => 2000])
            ->assertCreated()->assertJsonPath('transport_cost_cents', null)->assertJsonPath('sale_price_cents', 3000);
        $this->assertNull(Article::query()->where('code', 'V-63')->value('price_proposal_dismissed_cents'));
    }
}
