<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bulk change of purchase price, sale price and factor with a preview first.
 */
final class BulkPricesTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    public function test_guest_401_and_without_right_403(): void
    {
        $this->postJson('/api/articles/bulk-prices/preview', [])->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->postJson('/api/articles/bulk-prices/preview', [])->assertForbidden();
        $this->postJson('/api/articles/bulk-prices', [])->assertForbidden();
    }

    public function test_preview_shows_old_and_new_and_writes_nothing(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $fixed = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));

        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => [$fixed], 'sale' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '10']])
            ->assertOk()->assertJsonPath('changing', 1)->assertJsonPath('rows.0.before.sale', 2000)->assertJsonPath('rows.0.after.sale', 2200);
        $this->assertSame(2000, Article::query()->findOrFail($fixed)->sale_price_cents);
    }

    public function test_applies_sale_price_and_the_article_becomes_fixed(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));

        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'sale' => ['mode' => 'lower', 'unit' => 'amount', 'value' => '500']])
            ->assertOk()->assertJsonPath('done', 1);
        $article = Article::query()->findOrFail($id);
        $this->assertSame(1500, $article->sale_price_cents);
        $this->assertSame('vast', $article->price_mode);
    }

    public function test_cost_change_reprices_an_article_on_a_factor(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'F-1', 'cost_price_cents' => 1000, 'price_mode' => 'factor', 'price_factor' => '2.0000', 'sale_price_cents' => null])));

        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => [$id], 'cost' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '50']])
            ->assertOk()->assertJsonPath('rows.0.after.cost', 1500)->assertJsonPath('rows.0.after.sale', 3000);
        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'cost' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '50']])->assertOk()->assertJsonPath('done', 1);
        $article = Article::query()->findOrFail($id);
        $this->assertSame(1500, $article->cost_price_cents);
        $this->assertSame(3000, $article->sale_price_cents);
    }

    public function test_factor_change_puts_the_article_on_the_factor(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));

        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'factor' => ['mode' => 'set', 'value' => '1.5']])->assertOk()->assertJsonPath('done', 1);
        $article = Article::query()->findOrFail($id);
        $this->assertSame('factor', $article->price_mode);
        $this->assertSame('1.5000', $article->price_factor);
        $this->assertSame(1500, $article->sale_price_cents);
    }

    public function test_refuses_sale_and_factor_together_nothing_and_groups_are_skipped(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));
        $group = $this->idOf($this->postJson('/api/articles', [...$this->articleInput(['code' => 'G-1']), 'is_group' => true, 'options' => [['name' => 'Kleur', 'values' => ['rood']]]]));

        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => [$article], 'sale' => ['mode' => 'set', 'value' => '100'], 'factor' => ['mode' => 'set', 'value' => '2']])->assertUnprocessable()->assertJsonValidationErrors('factor');
        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => [$article]])->assertUnprocessable();
        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => [$group], 'sale' => ['mode' => 'set', 'value' => '100']])
            ->assertOk()->assertJsonPath('changing', 0)->assertJsonPath('skipped', 1);
        $this->postJson('/api/articles/bulk-prices', ['ids' => [$group], 'sale' => ['mode' => 'set', 'value' => '100']])->assertOk()->assertJsonPath('done', 0);
    }

    public function test_warns_about_a_deviating_factor(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $ids = [];
        foreach ([['A-1', '2.0000'], ['A-2', '2.0000'], ['A-3', '1.5000']] as [$code, $factor]) {
            $ids[] = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => $code, 'cost_price_cents' => 1000, 'price_mode' => 'factor', 'price_factor' => $factor, 'sale_price_cents' => null])));
        }
        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => $ids, 'cost' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '5']])
            ->assertOk()->assertJsonPath('deviating.common', '2.0000')->assertJsonCount(1, 'deviating.items')->assertJsonPath('deviating.items.0.code', 'A-3');
    }
}
