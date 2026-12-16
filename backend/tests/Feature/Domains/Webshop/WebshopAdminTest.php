<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\CatalogueFeed;
use App\Domains\Webshop\ShopClient;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The app side of the webshop: shop clients, category discounts and the webshop terms of an article.
 */
final class WebshopAdminTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    public function test_shop_clients_show_the_token_once(): void
    {
        $this->getJson('/api/webshop/clients')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/clients')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/webshop/clients', ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors('name');
        $created = $this->postJson('/api/webshop/clients', ['name' => 'Webshop apps01'])->assertCreated();
        $token = $created->json('token');
        $this->assertIsString($token);
        $this->assertStringStartsWith(ShopClient::PREFIX, $token);
        $created->assertJsonPath('token_hint', substr($token, -4));

        $list = $this->getJson('/api/webshop/clients')->assertOk()->assertJsonCount(1, 'clients');
        $this->assertStringNotContainsString($token, (string) $list->getContent());
        $this->getJson('/api/shop/catalogue', ['Authorization' => 'Bearer '.$token])->assertOk();

        $id = $created->json('id');
        $this->assertIsString($id);
        $this->postJson("/api/webshop/clients/{$id}/revoke")->assertOk()->assertJsonPath('revoked_at', fn (mixed $value): bool => is_string($value));
        $this->getJson('/api/shop/catalogue', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
        $this->postJson('/api/webshop/clients/019b0000-0000-7000-8000-000000000000/revoke')->assertNotFound();

        DB::table('shop_clients')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->postJson("/api/webshop/clients/{$id}/revoke")->assertNotFound();
        $this->getJson('/api/webshop/clients')->assertJsonCount(0, 'clients');
    }

    public function test_category_discounts_replace_the_list(): void
    {
        $category = $this->category('Sproeiers', $this->category('Beregening'));
        $this->putJson('/api/webshop/category-discounts', ['rules' => []])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->putJson('/api/webshop/category-discounts', ['rules' => []])->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/webshop/category-discounts', ['rules' => [['category_id' => $category->id, 'discount_bp' => 9001]]])
            ->assertUnprocessable()->assertJsonValidationErrors('rules.0.discount_bp');
        $this->putJson('/api/webshop/category-discounts', ['rules' => [['category_id' => '019b0000-0000-7000-8000-000000000000', 'discount_bp' => 500]]])
            ->assertUnprocessable()->assertJsonValidationErrors('rules.0.category_id');
        $this->putJson('/api/webshop/category-discounts', ['rules' => [['category_id' => $category->id, 'discount_bp' => 500], ['category_id' => $category->id, 'discount_bp' => 600]]])
            ->assertUnprocessable()->assertJsonValidationErrors('rules.0.category_id');

        $this->putJson('/api/webshop/category-discounts', ['rules' => [['category_id' => $category->id, 'discount_bp' => 1250]]])
            ->assertOk()->assertJsonPath('rules.0.discount_bp', 1250);
        $this->getJson('/api/webshop/category-discounts')->assertOk()->assertJsonCount(1, 'rules');

        // A category of another organisation cannot be given a discount.
        DB::table('item_categories')->where('id', $category->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/webshop/category-discounts')->assertJsonCount(1, 'rules');
        $this->putJson('/api/webshop/category-discounts', ['rules' => [['category_id' => $category->id, 'discount_bp' => 500]]])
            ->assertUnprocessable()->assertJsonValidationErrors('rules.0.category_id');
    }

    public function test_brand_and_search_texts_of_an_article(): void
    {
        $article = $this->shopArticle('B', 1000);
        $url = "/api/webshop/articles/{$article->id}/terms";
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $valid = ['published' => true, 'promo' => null, 'pack_size' => 1, 'min_qty' => 1, 'price_tiers' => []];
        $this->getJson($url)->assertOk()->assertJsonPath('brand', '')->assertJsonPath('seo_title', '')->assertJsonPath('seo_description', '');
        $this->putJson($url, [...$valid, 'seo_title' => str_repeat('x', 71)])->assertUnprocessable()->assertJsonValidationErrors('seo_title');
        $this->putJson($url, [...$valid, 'seo_description' => str_repeat('x', 161)])->assertUnprocessable()->assertJsonValidationErrors('seo_description');
        $this->putJson($url, [...$valid, 'brand' => ' Hunter ', 'seo_title' => 'Sproeier', 'seo_description' => 'Een sproeier'])
            ->assertOk()->assertJsonPath('brand', 'Hunter')->assertJsonPath('seo_title', 'Sproeier')->assertJsonPath('seo_description', 'Een sproeier');
        $this->getJson($url)->assertJsonPath('keywords', '');
        $this->putJson($url, [...$valid, 'keywords' => str_repeat('x', 501)])->assertUnprocessable()->assertJsonValidationErrors('keywords');
        $this->putJson($url, [...$valid, 'keywords' => ' presflo, drukschakelaar '])->assertOk()->assertJsonPath('keywords', 'presflo, drukschakelaar');
        $this->putJson($url, [...$valid, 'brand' => 'Hunter'])->assertOk()->assertJsonPath('keywords', 'presflo, drukschakelaar');
        // Without the keys they stay; an empty text clears one.
        $this->putJson($url, $valid)->assertOk()->assertJsonPath('brand', 'Hunter');
        $this->putJson($url, [...$valid, 'brand' => ''])->assertOk()->assertJsonPath('brand', '')->assertJsonPath('seo_title', 'Sproeier');

        $feed = collect(app(CatalogueFeed::class)->build()['articles'])->firstWhere('id', $article->id);
        $this->assertIsArray($feed);
        $this->assertNull($feed['brand']);
        $this->assertSame('Sproeier', $feed['seo_title']);
    }

    public function test_article_terms(): void
    {
        $article = $this->shopArticle('A', 1000, published: false);
        $url = "/api/webshop/articles/{$article->id}/terms";
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('planner')->create());
        $this->getJson($url)->assertForbidden();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson($url)->assertOk()->assertJsonPath('published', false)->assertJsonPath('promo', null);
        $valid = ['published' => true, 'promo' => null, 'pack_size' => 5, 'min_qty' => 7, 'price_tiers' => [['min_qty' => 50, 'discount_bp' => 1000], ['min_qty' => 20, 'discount_bp' => 500]]];
        $this->putJson($url, [...$valid, 'promo' => ['kind' => 'pct', 'value' => -10000]])->assertUnprocessable()->assertJsonValidationErrors('promo.value');
        $this->putJson($url, [...$valid, 'promo' => ['kind' => 'pct', 'value' => -1000, 'from' => '2026-12-20', 'until' => '2026-12-10']])->assertUnprocessable()->assertJsonValidationErrors('promo.until');
        $this->putJson($url, [...$valid, 'pack_size' => 9000, 'min_qty' => 9001])->assertUnprocessable()->assertJsonValidationErrors('min_qty');
        $this->putJson($url, [...$valid, 'price_tiers' => [['min_qty' => 1, 'discount_bp' => 100]]])->assertUnprocessable()->assertJsonValidationErrors('price_tiers.0.min_qty');

        $this->putJson($url, [...$valid, 'promo' => ['kind' => 'amount', 'value' => -150, 'from' => null, 'until' => null]])
            ->assertOk()
            ->assertJsonPath('published', true)
            ->assertJsonPath('min_qty', 10)
            ->assertJsonPath('price_tiers.0.min_qty', 20)
            ->assertJsonPath('promo.status', 'actief');

        $this->getJson('/api/webshop/articles/019b0000-0000-7000-8000-000000000000/terms')->assertNotFound();
        DB::table('articles')->where('id', $article->id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson($url)->assertNotFound();
        $this->putJson($url, $valid)->assertNotFound();
    }
}
