<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Articles\Bulk\ArticleCostChange;
use App\Domains\Articles\Bulk\ArticleCostChanges;
use App\Models\User;
use Carbon\CarbonImmutable;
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
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson('/api/articles/bulk-prices/preview', [])->assertForbidden();
        $this->postJson('/api/articles/bulk-prices', [])->assertForbidden();
    }

    public function test_preview_shows_old_and_new_and_writes_nothing(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $fixed = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));

        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => [$fixed], 'sale' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '10']])
            ->assertOk()->assertJsonPath('changing', 1)->assertJsonPath('rows.0.before.sale', 2000)->assertJsonPath('rows.0.after.sale', 2200);
        $this->assertSame(2000, Article::query()->findOrFail($fixed)->sale_price_cents);
    }

    public function test_applies_sale_price_and_the_article_becomes_fixed(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));

        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'sale' => ['mode' => 'lower', 'unit' => 'amount', 'value' => '500']])
            ->assertOk()->assertJsonPath('done', 1);
        $article = Article::query()->findOrFail($id);
        $this->assertSame(1500, $article->sale_price_cents);
        $this->assertSame('vast', $article->price_mode);
    }

    public function test_a_repeated_request_does_not_raise_the_prices_twice(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));
        $input = ['ids' => [$id], 'sale' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '5']];
        $basis = $this->postJson('/api/articles/bulk-prices/preview', $input)->assertOk()->json('basis');

        $this->postJson('/api/articles/bulk-prices', [...$input, 'basis' => $basis])->assertOk()->assertJsonPath('done', 1);
        // The answer got lost and the user clicks again (Melding: TAK-0391).
        $this->postJson('/api/articles/bulk-prices', [...$input, 'basis' => $basis])->assertConflict()->assertJsonPath('code', 'prices_changed');
        $this->assertSame(2100, Article::query()->findOrFail($id)->sale_price_cents);
    }

    public function test_cost_change_reprices_an_article_on_a_factor(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'F-1', 'cost_price_cents' => 1000, 'price_mode' => 'factor', 'price_factor' => '2.0000', 'sale_price_cents' => null])));

        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => [$id], 'cost' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '50']])
            ->assertOk()->assertJsonPath('rows.0.after.cost', 1500)->assertJsonPath('rows.0.after.sale', 2000);
        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'cost' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '50']])->assertOk()->assertJsonPath('done', 1);
        $article = Article::query()->findOrFail($id);
        $this->assertSame(1500, $article->cost_price_cents);
        // A new purchase price only proposes the factor price (Melding: TAK-0165).
        $this->assertSame(2000, $article->sale_price_cents);
        $this->getJson("/api/articles/{$id}")->assertOk()->assertJsonPath('price.proposal.proposed_cents', 3000);
    }

    public function test_factor_change_puts_the_article_on_the_factor(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));

        // The preview shows the same sale price the commit sets: a chosen factor is a direct change (TAK-0165).
        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => [$id], 'factor' => ['mode' => 'set', 'value' => '1.5']])
            ->assertOk()->assertJsonPath('rows.0.after.sale', 1500);
        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'factor' => ['mode' => 'set', 'value' => '1.5']])->assertOk()->assertJsonPath('done', 1);
        $article = Article::query()->findOrFail($id);
        $this->assertSame('factor', $article->price_mode);
        $this->assertSame('1.5000', $article->price_factor);
        $this->assertSame(1500, $article->sale_price_cents);
    }

    public function test_refuses_sale_and_factor_together_nothing_and_groups_are_skipped(): void
    {
        $this->actingAs(User::factory()->admin()->create());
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
        $this->actingAs(User::factory()->admin()->create());
        $ids = [];
        foreach ([['A-1', '2.0000'], ['A-2', '2.0000'], ['A-3', '1.5000']] as [$code, $factor]) {
            $ids[] = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => $code, 'cost_price_cents' => 1000, 'price_mode' => 'factor', 'price_factor' => $factor, 'sale_price_cents' => null])));
        }
        $this->postJson('/api/articles/bulk-prices/preview', ['ids' => $ids, 'cost' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '5']])
            ->assertOk()->assertJsonPath('deviating.common', '2.0000')->assertJsonCount(1, 'deviating.items')->assertJsonPath('deviating.items.0.code', 'A-3');
    }

    public function test_cost_with_a_future_date_is_planned_and_applied_when_due(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'F-1', 'cost_price_cents' => 1000, 'price_mode' => 'factor', 'price_factor' => '2.0000', 'sale_price_cents' => null])));
        $date = CarbonImmutable::now('Europe/Amsterdam')->addDays(10)->toDateString();
        $input = ['ids' => [$id], 'cost' => ['mode' => 'raise', 'unit' => 'pct', 'value' => '50'], 'cost_effective_on' => $date];

        $this->postJson('/api/articles/bulk-prices/preview', $input)->assertOk()->assertJsonPath('scheduled', true)->assertJsonPath('cost_effective_on', $date);
        $this->postJson('/api/articles/bulk-prices', $input)->assertOk()->assertJsonPath('done', 1)->assertJsonPath('scheduled', true);
        $this->assertSame(1000, Article::query()->findOrFail($id)->cost_price_cents);
        $this->assertSame(1, ArticleCostChange::query()->count());

        $this->assertSame(0, app(ArticleCostChanges::class)->applyDue());
        $this->assertSame(1, app(ArticleCostChanges::class)->applyDue($date));
        $article = Article::query()->findOrFail($id);
        $this->assertSame(1500, $article->cost_price_cents);
        $this->assertSame(2000, $article->sale_price_cents);
        $this->getJson("/api/articles/{$id}")->assertOk()->assertJsonPath('price.proposal.proposed_cents', 3000);
        $this->assertSame(0, ArticleCostChange::query()->count());
    }

    public function test_a_date_of_today_applies_at_once_and_a_past_date_is_refused(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));
        $today = CarbonImmutable::now('Europe/Amsterdam')->toDateString();

        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'cost' => ['mode' => 'set', 'value' => '1200'], 'cost_effective_on' => $today])->assertOk()->assertJsonPath('scheduled', false);
        $this->assertSame(1200, Article::query()->findOrFail($id)->cost_price_cents);
        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'cost' => ['mode' => 'set', 'value' => '1300'], 'cost_effective_on' => '2020-01-01'])->assertUnprocessable()->assertJsonValidationErrors('cost_effective_on');
    }

    public function test_a_later_immediate_cost_change_drops_the_plan(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'P-1', 'cost_price_cents' => 1000, 'sale_price_cents' => 2000])));
        $date = CarbonImmutable::now('Europe/Amsterdam')->addDays(5)->toDateString();

        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'cost' => ['mode' => 'set', 'value' => '1500'], 'cost_effective_on' => $date])->assertOk();
        $this->postJson('/api/articles/bulk-prices', ['ids' => [$id], 'cost' => ['mode' => 'set', 'value' => '1200']])->assertOk();

        $this->assertSame(0, ArticleCostChange::query()->count());
        $this->assertSame(0, app(ArticleCostChanges::class)->applyDue($date));
        $this->assertSame(1200, Article::query()->findOrFail($id)->cost_price_cents);
    }

    public function test_ids_endpoint_returns_the_articles_of_the_filter(): void
    {
        $this->actingAs(User::factory()->staff()->create());
        $this->postJson('/api/articles', $this->articleInput(['code' => 'ZZ-1', 'name' => 'Zeef alpha']))->assertCreated();
        $this->postJson('/api/articles', $this->articleInput(['code' => 'ZZ-2', 'name' => 'Zeef beta']))->assertCreated();
        $this->postJson('/api/articles', $this->articleInput(['code' => 'YY-1', 'name' => 'Anders']))->assertCreated();

        $this->getJson('/api/articles/ids?q=Zeef')->assertOk()->assertJsonPath('total', 2)->assertJsonCount(2, 'data')->assertJsonPath('max', 500)->assertJsonPath('data.0.group_id', null);
        $this->getJson('/api/articles/ids')->assertOk()->assertJsonPath('total', 3);
    }

    public function test_ids_endpoint_needs_the_right(): void
    {
        $this->getJson('/api/articles/ids')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/ids')->assertForbidden();
    }

    public function test_a_factor_with_a_later_cost_shows_the_sale_price_that_is_set_now(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'F-1', 'cost_price_cents' => 1000, 'price_mode' => 'factor', 'price_factor' => '2.0000', 'sale_price_cents' => null])));
        $input = [
            'ids' => [$id], 'cost' => ['mode' => 'set', 'value' => '1500'], 'factor' => ['mode' => 'set', 'value' => '3'],
            'cost_effective_on' => CarbonImmutable::now('Europe/Amsterdam')->addDays(10)->toDateString(),
        ];

        $this->postJson('/api/articles/bulk-prices/preview', $input)->assertOk()->assertJsonPath('rows.0.after.cost', 1500)->assertJsonPath('rows.0.after.sale', 3000);
        $this->postJson('/api/articles/bulk-prices', $input)->assertOk();
        $this->assertSame(3000, Article::query()->findOrFail($id)->sale_price_cents);

        // Without the later date both change now, so the new purchase price counts.
        unset($input['cost_effective_on']);
        $this->postJson('/api/articles/bulk-prices/preview', $input)->assertOk()->assertJsonPath('rows.0.after.sale', 4500);
    }
}
