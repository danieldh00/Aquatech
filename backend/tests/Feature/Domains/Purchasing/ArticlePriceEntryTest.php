<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\Article;
use App\Domains\Purchasing\PriceListImport;
use App\Domains\Purchasing\SupplierPriceChange;
use App\Domains\Purchasing\SupplierPriceHistory;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A purchase price with an effective date typed on an article, and the price history per article (Melding: TAK-0065).
 */
final class ArticlePriceEntryTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_routes_need_login_the_right_and_a_known_article(): void
    {
        $unknown = '0193a1c2-7d4e-7f00-8a00-000000000000';
        $this->postJson("/api/purchasing/articles/{$unknown}/prices", [])->assertUnauthorized();
        $this->getJson("/api/purchasing/articles/{$unknown}/price-history")->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->postJson("/api/purchasing/articles/{$unknown}/prices", [])->assertForbidden();
        $this->getJson("/api/purchasing/articles/{$unknown}/price-history")->assertForbidden();

        $this->stockUser();
        $supplier = $this->supplier();
        $this->postJson("/api/purchasing/articles/{$unknown}/prices", ['supplier_id' => $supplier->id, 'cost_price_cents' => 100])->assertNotFound();
        $this->getJson("/api/purchasing/articles/{$unknown}/price-history")->assertNotFound();
    }

    public function test_input_is_validated_and_the_supplier_must_be_linked(): void
    {
        $this->stockUser();
        $supplier = $this->supplier('Linked');
        $other = $this->supplier('Other');
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 1000]]);
        $url = "/api/purchasing/articles/{$article}/prices";

        $this->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors(['supplier_id', 'cost_price_cents']);
        $this->postJson($url, ['supplier_id' => $supplier->id, 'cost_price_cents' => 0])->assertUnprocessable()->assertJsonValidationErrors('cost_price_cents');
        $this->postJson($url, ['supplier_id' => $supplier->id, 'cost_price_cents' => 100, 'effective_on' => '01-04-2027'])->assertUnprocessable()->assertJsonValidationErrors('effective_on');
        $this->postJson($url, ['supplier_id' => $supplier->id, 'cost_price_cents' => 100, 'discount_pct' => 100])->assertUnprocessable()->assertJsonValidationErrors('discount_pct');
        $this->postJson($url, ['supplier_id' => $other->id, 'cost_price_cents' => 100])->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $this->assertSame(0, SupplierPriceHistory::query()->count());
    }

    public function test_a_price_effective_today_applies_at_once_and_the_sale_price_follows(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['price_mode' => 'factor', 'price_factor' => 2, 'cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);

        $this->postJson("/api/purchasing/articles/{$article}/prices", ['supplier_id' => $supplier->id, 'cost_price_cents' => 1200, 'gross_price_cents' => 2000, 'discount_pct' => 40])
            ->assertCreated()->assertJsonPath('result', 'toegepast')->assertJsonPath('effective_on', '2027-03-01');

        $changed = Article::query()->findOrFail($article);
        $this->assertSame(1200, $changed->cost_price_cents);
        // The sale price waits for Overnemen (Melding: TAK-0165).
        $this->assertSame(2000, $changed->sale_price_cents);
        $this->getJson("/api/articles/{$article}")->assertOk()->assertJsonPath('price.proposal.proposed_cents', 2400);
        $this->getJson("/api/purchasing/articles/{$article}/price-history")->assertOk()
            ->assertJsonCount(0, 'pending')
            ->assertJsonPath('history.0.source', 'handmatig')
            ->assertJsonPath('history.0.cost_price_cents', 1200)
            ->assertJsonPath('history.0.gross_price_cents', 2000)
            ->assertJsonPath('history.0.discount_pct', '40.00')
            ->assertJsonPath('history.0.effective_on', '2027-03-01');
    }

    public function test_a_later_date_waits_and_applies_on_that_day_with_history(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['price_mode' => 'factor', 'price_factor' => 2, 'cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);
        $url = "/api/purchasing/articles/{$article}/prices";

        $this->postJson($url, ['supplier_id' => $supplier->id, 'cost_price_cents' => 1500, 'effective_on' => '2027-04-01'])
            ->assertCreated()->assertJsonPath('result', 'ingepland');
        $this->assertSame(1000, Article::query()->findOrFail($article)->cost_price_cents);
        $this->getJson("/api/purchasing/articles/{$article}/price-history")->assertOk()
            ->assertJsonCount(0, 'history')
            ->assertJsonPath('pending.0.cost_price_cents', 1500)
            ->assertJsonPath('pending.0.source', 'ingepland')
            ->assertJsonPath('pending.0.effective_on', '2027-04-01');

        // A newer date replaces the waiting one (one per article and supplier).
        $this->postJson($url, ['supplier_id' => $supplier->id, 'cost_price_cents' => 1600, 'effective_on' => '2027-04-01'])->assertCreated();
        $this->assertSame(1, SupplierPriceChange::query()->count());

        $import = $this->app->make(PriceListImport::class);
        $this->assertSame(0, $import->applyDueChanges('2027-03-31'));
        $this->assertSame(1, $import->applyDueChanges('2027-04-01'));

        $changed = Article::query()->findOrFail($article);
        $this->assertSame(1600, $changed->cost_price_cents);
        $this->assertSame(2000, $changed->sale_price_cents);
        $this->getJson("/api/articles/{$article}")->assertOk()->assertJsonPath('price.proposal.proposed_cents', 3200);
        $this->getJson("/api/purchasing/articles/{$article}/price-history")->assertOk()
            ->assertJsonCount(0, 'pending')
            ->assertJsonCount(1, 'history')
            ->assertJsonPath('history.0.cost_price_cents', 1600)
            ->assertJsonPath('history.0.effective_on', '2027-04-01');
    }

    public function test_a_back_dated_price_is_refused_when_a_newer_one_is_current(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);
        $url = "/api/purchasing/articles/{$article}/prices";
        $this->postJson($url, ['supplier_id' => $supplier->id, 'cost_price_cents' => 1200])->assertCreated();

        $this->postJson($url, ['supplier_id' => $supplier->id, 'cost_price_cents' => 900, 'effective_on' => '2027-01-01'])
            ->assertUnprocessable()->assertJsonValidationErrors('effective_on');
        $this->assertSame(1200, Article::query()->findOrFail($article)->cost_price_cents);
        $this->assertSame(1, SupplierPriceHistory::query()->count());
    }

    public function test_a_price_list_leaves_history_per_article(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);

        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '12,00']], 'file_name' => 'lijst-2027.xlsx'])->assertOk();

        $this->getJson("/api/purchasing/articles/{$article}/price-history")->assertOk()
            ->assertJsonPath('history.0.source', 'prijslijst')
            ->assertJsonPath('history.0.cost_price_cents', 1200)
            ->assertJsonPath('history.0.file_name', 'lijst-2027.xlsx');
    }

    public function test_an_archived_article_refuses_a_price(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 1000]]);
        Article::query()->whereKey($article)->update(['archived_at' => now()]);

        $this->postJson("/api/purchasing/articles/{$article}/prices", ['supplier_id' => $supplier->id, 'cost_price_cents' => 100])->assertUnprocessable()->assertJsonValidationErrors('article');
    }
}
