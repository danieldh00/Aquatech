<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Articles\Category;
use App\Domains\Articles\Composition\ArticleComponent;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Purchasing\PriceListImport;
use App\Domains\Purchasing\SupplierDiscountRule;
use App\Domains\Purchasing\SupplierPriceChange;
use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The rest of reading a supplier price list (ADR 0127, Melding: TAK-0015): discount rules per article and category,
 * an effective date in the future, linking or adding unknown rows, and archiving articles that vanished from the list.
 */
final class PriceListRestTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_discount_rules_need_login_the_right_and_valid_input(): void
    {
        $supplier = $this->supplier();
        $url = "/api/purchasing/suppliers/{$supplier->id}/discount-rules";
        $this->getJson($url)->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson($url)->assertForbidden();

        $this->stockUser();
        $this->getJson('/api/purchasing/suppliers/0193a1c2-7d4e-7f00-8a00-000000000000/discount-rules')->assertNotFound();
        $this->putJson($url, ['rules' => [['discount_pct' => 10]]])->assertUnprocessable()->assertJsonValidationErrors('rules.0');
        $this->putJson($url, ['rules' => [['category_id' => '0193a1c2-7d4e-7f00-8a00-000000000000', 'discount_pct' => 10]]])
            ->assertUnprocessable()->assertJsonValidationErrors('rules.0.category_id');
        $article = $this->article('A-1');
        $this->putJson($url, ['rules' => [['article_id' => $article, 'discount_pct' => 100]]])->assertUnprocessable()->assertJsonValidationErrors('rules.0.discount_pct');

        $this->putJson($url, ['rules' => [['article_code' => 'B-9', 'discount_pct' => 5]]])->assertUnprocessable()->assertJsonValidationErrors('rules.0.article_code');
        $this->putJson($url, ['rules' => [['article_code' => 'a-1', 'discount_pct' => 12.5]]])->assertOk()
            ->assertJsonPath('rules.0.article_id', $article)
            ->assertJsonPath('rules.0.article_code', 'A-1')
            ->assertJsonPath('rules.0.discount_pct', '12.50');
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'rules');
        $this->putJson($url, ['rules' => []])->assertOk()->assertJsonCount(0, 'rules');
    }

    public function test_article_rule_beats_category_rule_beats_the_list_discount(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $top = Category::query()->forceCreate(['name' => 'Sproeiers', 'level' => 1]);
        $sub = Category::query()->forceCreate(['name' => 'Rotors', 'level' => 2, 'parent_id' => $top->id]);
        $inSub = $this->article('A-1', ['category_id' => $sub->id]);
        $own = $this->article('B-2', ['category_id' => $sub->id]);
        $loose = $this->article('C-3');
        $this->putJson("/api/purchasing/suppliers/{$supplier->id}/discount-rules", ['rules' => [
            ['category_id' => $top->id, 'discount_pct' => 30],
            ['article_id' => $own, 'discount_pct' => 50],
        ]])->assertOk();

        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", [
            'headers' => ['Artikelcode', 'Brutoprijs'],
            'rows' => [['A-1', '10,00'], ['B-2', '10,00'], ['C-3', '10,00']],
            'discount_pct' => 10,
        ])->assertOk()
            // The rule of the parent category counts for the subcategory.
            ->assertJsonPath('results.0.new_cost_price_cents', 700)
            ->assertJsonPath('results.0.discount_source', 'categorie')
            ->assertJsonPath('results.1.new_cost_price_cents', 500)
            ->assertJsonPath('results.1.discount_source', 'artikel')
            ->assertJsonPath('results.2.new_cost_price_cents', 900)
            ->assertJsonPath('results.2.discount_source', 'lijst');
        $this->assertSame(1, SupplierDiscountRule::query()->whereNotNull('article_id')->count());
        $this->assertNotSame('', $inSub.$loose);
    }

    public function test_a_future_effective_date_puts_prices_aside_until_that_day(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);
        $list = ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '12,00']], 'effective_on' => '2027-04-01'];

        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", [...$list, 'effective_on' => '2030-01-01'])->assertUnprocessable()->assertJsonValidationErrors('effective_on');
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", $list)->assertOk()->assertJsonPath('deferred', true)->assertJsonPath('effective_on', '2027-04-01');
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", $list)->assertOk()->assertJsonPath('scheduled', 1)->assertJsonPath('changed', 0);
        $this->assertSame(1000, Article::query()->findOrFail($article)->cost_price_cents);

        $this->getJson('/api/purchasing/price-changes?supplier_id='.$supplier->id)->assertOk()
            ->assertJsonPath('changes.0.code', 'A-1')
            ->assertJsonPath('changes.0.cost_price_cents', 1200)
            ->assertJsonPath('changes.0.current_cost_price_cents', 1000);

        $import = $this->app->make(PriceListImport::class);
        $this->assertSame(0, $import->applyDueChanges('2027-03-31'));
        $this->assertSame(1, $import->applyDueChanges('2027-04-01'));
        $this->assertSame(1200, Article::query()->findOrFail($article)->cost_price_cents);
        $this->assertSame(0, SupplierPriceChange::query()->count());
    }

    public function test_a_waiting_price_can_be_cancelled(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '12,00']], 'effective_on' => '2027-04-01'])->assertOk();
        $change = SupplierPriceChange::query()->sole();

        $this->deleteJson('/api/purchasing/price-changes/0193a1c2-7d4e-7f00-8a00-000000000000')->assertNotFound();
        $this->deleteJson("/api/purchasing/price-changes/{$change->id}")->assertNoContent();
        $this->assertSame(0, SupplierPriceChange::query()->count());
    }

    public function test_unknown_rows_get_suggestions_and_are_only_linked_or_added_on_request(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $existing = $this->article('KBI.20.12', ['name' => 'Koppeling knel 20 x 1/2 binnendraad']);
        $table = [
            'headers' => ['Artikelnummer', 'Omschrijving', 'Inkoopprijs', 'EAN'],
            'rows' => [
                ['BO-77', 'Koppeling knel 20 x 1/2 bi', '2,50', ''],
                ['BO-78', 'Nieuwe sproeier', '9,00', '8712345678906'],
                ['BO-79', 'Wordt overgeslagen', '1,00', ''],
            ],
        ];

        $preview = $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", $table)->assertOk()
            ->assertJsonPath('counts.onbekend', 3)
            ->assertJsonPath('results.0.suggestions.0.article_id', $existing);
        $this->assertSame([], $preview->json('results.1.suggestions'));

        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", [...$table, 'links' => [['line' => 2, 'article_id' => $existing]], 'creates' => [3]])->assertOk()
            ->assertJsonPath('linked', 1)
            ->assertJsonPath('created', 1)
            ->assertJsonPath('skipped', 1);

        $this->assertSame(250, Article::query()->findOrFail($existing)->cost_price_cents);
        $created = Article::query()->where('code', 'BO-78')->sole();
        $this->assertSame('Nieuwe sproeier', $created->name);
        $this->assertSame(900, $created->cost_price_cents);
        $this->assertSame('factor', $created->price_mode);
        $this->assertSame('8712345678906', $created->ean);
        $this->assertFalse(ShopArticleTerms::query()->where('article_id', $created->id)->where('published', true)->exists());
        $this->assertFalse(Article::query()->where('code', 'BO-79')->exists());

        // The same list again: everything is known now, a second link to the same article is refused.
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", $table)->assertOk()->assertJsonPath('counts.ongewijzigd', 2);
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", [...$table, 'links' => [['line' => 4, 'article_id' => $existing]]])->assertOk()
            ->assertJsonPath('linked', 0)
            ->assertJsonPath('failed.0.line', 4);
    }

    public function test_vanished_articles_are_reported_and_archived_only_without_another_supplier(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $rain = $this->supplier('Rain');
        $only = $this->article('A-1', ['cost_price_cents' => 1000]);
        $shared = $this->article('B-2', ['cost_price_cents' => 1000]);
        $stays = $this->article('C-3', ['cost_price_cents' => 1000]);
        $this->link($only, [[$bosta, 1000]]);
        $this->link($shared, [[$bosta, 1000], [$rain, 1100]]);
        $this->link($stays, [[$bosta, 1000]]);
        $first = ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '10,00'], ['B-2', '10,00'], ['C-3', '10,00']]];
        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/apply", $first)->assertOk();
        $second = ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['C-3', '10,50']]];

        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/preview", $second)->assertOk()
            ->assertJsonCount(2, 'vanished')
            ->assertJsonPath('vanished.0.code', 'A-1')
            ->assertJsonPath('vanished.0.can_archive', true)
            ->assertJsonPath('vanished.1.code', 'B-2')
            ->assertJsonPath('vanished.1.can_archive', false);

        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/apply", [...$second, 'archive' => [$only, $shared]])->assertOk()
            ->assertJsonPath('archived', 1)
            ->assertJsonCount(1, 'failed');
        $this->assertNotNull(Article::query()->findOrFail($only)->archived_at);
        $this->assertNull(Article::query()->findOrFail($shared)->archived_at);
    }

    public function test_price_changes_need_login_and_the_right(): void
    {
        $this->getJson('/api/purchasing/price-changes')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('klant')->create());
        $this->getJson('/api/purchasing/price-changes')->assertForbidden();
    }

    public function test_an_added_article_gets_the_sale_price_of_the_supplier_factor(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $supplier->forceFill(['price_factor' => '2.0000'])->save();
        $table = ['headers' => ['Artikelnummer', 'Omschrijving', 'Inkoopprijs'], 'rows' => [['BO-78', 'Nieuwe sproeier', '9,00']]];

        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", [...$table, 'creates' => [2]])->assertOk()->assertJsonPath('created', 1);

        $this->assertSame(1800, Article::query()->where('code', 'BO-78')->value('sale_price_cents'));
    }

    public function test_a_vanished_article_that_is_a_part_of_a_composed_product_stays(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $part = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($part, [[$supplier, 1000]]);
        $product = Article::query()->findOrFail($this->article('SET-1'));
        app(Compositions::class)->save($product, [['article_id' => $part, 'quantity' => 10_000]]);
        $headers = ['Artikelcode', 'Inkoopprijs'];
        $this->article('C-3', ['cost_price_cents' => 1000]);
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", ['headers' => $headers, 'rows' => [['A-1', '10,00']]])->assertOk();

        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", ['headers' => $headers, 'rows' => [['C-3', '10,50']], 'archive' => [$part]])->assertOk()
            ->assertJsonPath('archived', 0)
            ->assertJsonPath('failed.0.message', 'A-1: Dit artikel is een onderdeel van SET-1. Haal het daar eerst uit de samenstelling.');
        $this->assertNull(Article::query()->findOrFail($part)->archived_at);
    }

    /** A composition that is saved while the list is applied counts too (Melding: TAK-0455). */
    public function test_a_vanished_article_that_becomes_a_part_meanwhile_stays(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $part = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($part, [[$supplier, 1000]]);
        $product = $this->article('SET-1');
        $this->article('C-3', ['cost_price_cents' => 1000]);
        $headers = ['Artikelcode', 'Inkoopprijs'];
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", ['headers' => $headers, 'rows' => [['A-1', '10,00']]])->assertOk();
        $done = false;
        DB::listen(static function (QueryExecuted $query) use (&$done, $product, $part): void {
            if (! $done && str_contains((string) json_encode($query->bindings), 'article-compositions:')) {
                $done = true;
                (new ArticleComponent)->forceFill(['article_id' => $product, 'component_id' => $part, 'quantity' => '1', 'sort' => 1])->save();
            }
        });

        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", ['headers' => $headers, 'rows' => [['C-3', '10,50']], 'archive' => [$part]])->assertOk()
            ->assertJsonPath('archived', 0)->assertJsonCount(1, 'failed');
        $this->assertNull(Article::query()->findOrFail($part)->archived_at);
    }

    /** Without a preferred supplier the article follows its first supplier, also for a later or a typed price (Melding: TAK-0388). */
    public function test_a_later_and_a_typed_price_reach_an_article_without_a_preferred_supplier(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $first = $this->supplier('Bosta');
        $second = $this->supplier('Rain');
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [
            ['supplier_id' => $first->id, 'cost_price_cents' => 1000, 'order_qty' => 1, 'preferred' => false],
        ]])->assertOk();
        CarbonImmutable::setTestNow('2027-03-01 10:01:00');
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [
            ['supplier_id' => $first->id, 'cost_price_cents' => 1000, 'order_qty' => 1, 'preferred' => false],
            ['supplier_id' => $second->id, 'cost_price_cents' => 900, 'order_qty' => 1, 'preferred' => false],
        ]])->assertOk();
        $list = ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '12,00']], 'effective_on' => '2027-04-01'];

        $this->postJson("/api/purchasing/price-lists/{$first->id}/apply", $list)->assertOk()->assertJsonPath('scheduled', 1);
        $this->app->make(PriceListImport::class)->applyDueChanges('2027-04-01');
        $this->assertSame(1200, Article::query()->findOrFail($article)->cost_price_cents);

        CarbonImmutable::setTestNow('2027-04-02 10:00:00');
        $this->postJson("/api/purchasing/articles/{$article}/prices", ['supplier_id' => $first->id, 'cost_price_cents' => 1300])->assertSuccessful();
        $this->assertSame(1300, Article::query()->findOrFail($article)->cost_price_cents);
        $this->postJson("/api/purchasing/articles/{$article}/prices", ['supplier_id' => $second->id, 'cost_price_cents' => 800])->assertSuccessful();
        $this->assertSame(1300, Article::query()->findOrFail($article)->cost_price_cents);
    }

    public function test_a_newer_list_with_the_current_price_cancels_the_waiting_price(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);
        $list = fn (string $price, array $extra = []): array => ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', $price]], ...$extra];

        foreach ([[], ['effective_on' => '2027-04-01']] as $extra) {
            $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", $list('12,00', ['effective_on' => '2027-04-01']))->assertOk()->assertJsonPath('scheduled', 1);
            $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", $list('10,00', $extra))->assertOk()
                ->assertJsonPath('results.0.status', 'ongewijzigd')
                ->assertJsonPath('results.0.warnings.0', 'De klaarstaande prijs van 12,00 per 1 apr 2027 vervalt.')
                ->assertJsonPath('results.0.drops_waiting', true);
            $this->assertSame(1, SupplierPriceChange::query()->count());
            // A row the user leaves out keeps the waiting price.
            $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", $list('10,00', [...$extra, 'exclude' => [2]]))->assertOk();
            $this->assertSame(1, SupplierPriceChange::query()->count());
            $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", $list('10,00', $extra))->assertOk()->assertJsonPath('unchanged', 1);
            $this->assertSame(0, SupplierPriceChange::query()->count());
        }
    }

    public function test_an_article_now_bought_only_elsewhere_cannot_be_archived_from_the_list(): void
    {
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $rain = $this->supplier('Rain');
        $moved = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->article('B-2');
        $this->link($moved, [[$bosta, 1000]]);
        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/apply", ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '10,00']]])->assertOk();
        $this->link($moved, [[$rain, 900]]);

        $this->postJson("/api/purchasing/price-lists/{$bosta->id}/preview", ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['B-2', '5,00']]])->assertOk()
            ->assertJsonPath('vanished.0.code', 'A-1')->assertJsonPath('vanished.0.other_suppliers', 1)->assertJsonPath('vanished.0.can_archive', false);
    }

    public function test_an_article_with_a_wrong_row_is_not_reported_as_vanished(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        foreach (['A-1', 'B-2', 'C-3'] as $code) {
            $this->link($this->article($code, ['cost_price_cents' => 1000, ...($code === 'C-3' ? ['ean' => '8712345678906'] : [])]), [[$supplier, 1000]]);
        }
        $headers = ['Artikelcode', 'EAN', 'Inkoopprijs'];
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", ['headers' => $headers, 'rows' => [['A-1', '', '10,00'], ['B-2', '', '10,00'], ['C-3', '', '10,00']]])->assertOk();

        // The price of A-1 cannot be read and the keys of the second row point at B-2 and C-3: all three are in the list.
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", ['headers' => $headers, 'rows' => [['A-1', '', 'op aanvraag'], ['B-2', '8712345678906', '10,00']]])->assertOk()
            ->assertJsonPath('counts.fout', 2)->assertJsonCount(0, 'vanished');
        // A good row after a wrong one of the same article still counts.
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", ['headers' => $headers, 'rows' => [['A-1', '', 'op aanvraag'], ['A-1', '', '11,00']]])->assertOk()
            ->assertJsonPath('counts.fout', 1)->assertJsonPath('counts.wijzigt', 1);
    }

    public function test_a_net_price_above_the_gross_price_is_flagged_and_can_be_imported(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);
        $list = ['headers' => ['Artikelcode', 'Brutoprijs', 'Inkoopprijs'], 'rows' => [['A-1', '10,00', '11,00']]];

        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", $list)->assertOk()
            ->assertJsonPath('results.0.discount_pct', null)
            ->assertJsonPath('results.0.warnings.1', 'De inkoopprijs is hoger dan de brutoprijs. Controleer of de kolommen goed gekozen zijn.');
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", $list)->assertOk()->assertJsonPath('changed', 1)->assertJsonCount(0, 'failed');
        $this->assertSame(1100, Article::query()->findOrFail($article)->cost_price_cents);
    }

    public function test_the_order_quantity_and_lead_time_wait_with_the_price(): void
    {
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1', ['cost_price_cents' => 1000]);
        $this->link($article, [[$supplier, 1000]]);
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/apply", [
            'headers' => ['Artikelcode', 'Inkoopprijs', 'Bestelhoeveelheid', 'Levertijd'], 'rows' => [['A-1', '12,00', '25', '14']], 'effective_on' => '2027-04-01',
        ])->assertOk()->assertJsonPath('scheduled', 1);
        $this->assertSame(1, ArticleSupplier::query()->sole()->order_qty);

        $this->app->make(PriceListImport::class)->applyDueChanges('2027-04-01');
        $link = ArticleSupplier::query()->sole();
        $this->assertSame([25, 14], [$link->order_qty, $link->lead_days]);
    }
}
