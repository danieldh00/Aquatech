<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditEntry;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The sale price follows the price factor automatically: article > preferred supplier > deepest category > default,
 * then the rounding.
 */
final class PriceFactorTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase;

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function settings(array $extra = []): array
    {
        return ['default_factor' => 2, 'rounding_mode' => 'cent', 'rounding_direction' => 'dichtstbij', 'categories' => [], 'suppliers' => [], ...$extra];
    }

    public function test_reading_needs_voorraad_and_changing_needs_beheer(): void
    {
        $this->getJson('/api/articles/price-settings')->assertUnauthorized();
        $this->putJson('/api/articles/price-settings', $this->settings())->assertUnauthorized();

        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/price-settings')->assertForbidden();

        // The factor gives the purchase price away, so nobody but Beheerder sees or changes it (ADR 0171).
        $this->actingAs(User::factory()->staff()->create());
        $this->getJson('/api/articles/price-settings')->assertForbidden();
        $this->putJson('/api/articles/price-settings', $this->settings())->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/articles/price-settings')->assertOk()->assertJsonPath('rounding_mode', 'cent');
    }

    public function test_settings_reject_wrong_input(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson('/api/articles/price-settings', [])->assertUnprocessable()->assertJsonValidationErrors(['rounding_mode', 'rounding_direction', 'categories', 'suppliers']);
        $this->putJson('/api/articles/price-settings', $this->settings(['default_factor' => 80]))->assertUnprocessable()
            ->assertJsonPath('errors.default_factor.0', 'Een factor is een getal van 0,1 tot en met 50.');
        $this->putJson('/api/articles/price-settings', $this->settings(['rounding_mode' => 'x.50']))->assertUnprocessable()->assertJsonValidationErrors('rounding_mode');
        $this->putJson('/api/articles/price-settings', $this->settings(['suppliers' => [['id' => '019b0000-0000-7000-8000-000000000000', 'factor' => 2]]]))
            ->assertUnprocessable()->assertJsonValidationErrors('suppliers');
    }

    public function test_the_overview_lists_factor_articles_with_remarks_first_and_exports_to_excel(): void
    {
        $this->getJson('/api/articles/price-overview')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/price-overview')->assertForbidden();
        $this->getJson('/api/articles/price-overview/export')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/articles/price-settings', $this->settings(['default_factor' => null]))->assertOk();
        $this->postJson('/api/articles', $this->articleInput(['code' => 'A', 'price_mode' => 'factor', 'cost_price_cents' => 1000, 'price_factor' => 2]))->assertCreated();
        $this->postJson('/api/articles', $this->articleInput(['code' => 'B', 'price_mode' => 'factor', 'cost_price_cents' => 1000]))->assertCreated();
        $this->postJson('/api/articles', $this->articleInput(['code' => 'C', 'cost_price_cents' => 1000, 'sale_price_cents' => 1500]))->assertCreated();

        $this->getJson('/api/articles/price-overview')->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', 'B')->assertJsonPath('data.0.problem', 'Geen factor ingesteld')
            ->assertJsonPath('data.1.code', 'A')->assertJsonPath('data.1.new_price_cents', 2000)->assertJsonPath('data.1.problem', '');

        $file = $this->get('/api/articles/price-overview/export')->assertOk();
        $table = (new XlsxReader)->read((string) $file->getContent());
        $this->assertSame('Code', $table['headers'][0]);
        $this->assertCount(2, $table['rows']);
    }

    public function test_the_most_specific_factor_wins_and_a_changed_price_waits_as_a_proposal(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $category = $this->category();
        $supplier = $this->supplier('Bosta');

        $plain = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'P', 'price_mode' => 'factor', 'cost_price_cents' => 1000, 'category_id' => $category->id])));
        $own = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'O', 'price_mode' => 'factor', 'cost_price_cents' => 1000, 'price_factor' => 3])));
        $fixed = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'F', 'cost_price_cents' => 1000, 'sale_price_cents' => 1234])));
        // A new article gets its price from the factor at once.
        $this->assertSame(3000, Article::query()->findOrFail($own)->sale_price_cents);

        // Settings change no price by themselves (TAK-0165): O gets a proposal (P already is at 19.95); Overnemen applies it.
        $this->putJson('/api/articles/price-settings', $this->settings(['rounding_mode' => 'x.95']))->assertOk()->assertJsonPath('factor_articles', 2);
        $this->assertSame(3000, Article::query()->findOrFail($own)->sale_price_cents);
        $this->getJson('/api/articles/price-proposals')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'O');
        $this->postJson('/api/articles/price-proposals/accept', ['ids' => [$plain, $own, $fixed]])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame(1995, Article::query()->findOrFail($plain)->sale_price_cents);
        $this->assertSame(2995, Article::query()->findOrFail($own)->sale_price_cents);
        $this->assertSame(1234, Article::query()->findOrFail($fixed)->sale_price_cents);

        $this->putJson('/api/articles/price-settings', $this->settings(['categories' => [['id' => $category->id, 'factor' => 2.5]]]))->assertOk();
        $this->getJson("/api/articles/{$plain}")->assertOk()->assertJsonPath('price.proposal.proposed_cents', 2500)->assertJsonPath('price.proposal.current_cents', 1995);
        $this->postJson('/api/articles/price-proposals/accept', ['ids' => [$plain]])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame(2500, Article::query()->findOrFail($plain)->sale_price_cents);

        // The preferred supplier comes before the category.
        $this->putJson('/api/articles/price-settings', $this->settings([
            'categories' => [['id' => $category->id, 'factor' => 2.5]],
            'suppliers' => [['id' => $supplier->id, 'factor' => 1.5]],
        ]))->assertOk();
        $this->putJson("/api/articles/{$plain}/suppliers", ['suppliers' => [['supplier_id' => $supplier->id, 'preferred' => true]]])
            ->assertOk()->assertJsonPath('sale_price_cents', 2500)->assertJsonPath('price.source', 'leverancier')->assertJsonPath('price.proposal.proposed_cents', 1500);

        // A new cost price only proposes; Negeren keeps the price and hides that proposal; an own factor chosen on the article applies at once.
        $this->putJson("/api/articles/{$plain}", $this->articleInput(['code' => 'P', 'price_mode' => 'factor', 'cost_price_cents' => 2000, 'sale_price_cents' => 2500, 'category_id' => $category->id]))
            ->assertOk()->assertJsonPath('sale_price_cents', 2500)->assertJsonPath('price.proposal.proposed_cents', 3000);
        $this->postJson('/api/articles/price-proposals/dismiss', ['ids' => [$plain]])->assertOk()->assertJsonPath('changed', 1);
        $this->getJson("/api/articles/{$plain}")->assertOk()->assertJsonPath('sale_price_cents', 2500)->assertJsonPath('price.proposal', null);
        $this->getJson('/api/articles/price-proposals')->assertOk()->assertJsonPath('truncated', false)->assertJsonMissing(['id' => $plain]);
        $this->assertTrue(AuditEntry::query()->where('event', 'articles.price_proposal_dismissed')->where('context->article', 'P')->exists());
        $this->putJson("/api/articles/{$plain}", $this->articleInput(['code' => 'P', 'price_mode' => 'factor', 'cost_price_cents' => 2000, 'price_factor' => 2, 'category_id' => $category->id]))
            ->assertOk()->assertJsonPath('sale_price_cents', 4000)->assertJsonPath('price.proposal', null);
        $this->assertTrue(AuditEntry::query()->where('event', 'articles.price_automatic')->where('context->article', 'P')->exists());
    }

    public function test_the_kostprijs_adds_the_inbound_transport_and_the_margin_uses_it(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/articles/price-settings', $this->settings(['default_factor' => 4, 'rounding_mode' => 'cent']))->assertOk();
        // ATN.PF230V13A from the melding: purchase 20.73, factor 4, price 82.92 before transport.
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'ATN', 'price_mode' => 'factor', 'cost_price_cents' => 2073])));
        $this->getJson("/api/articles/{$id}")->assertOk()->assertJsonPath('sale_price_cents', 8292)->assertJsonPath('price.cost_cents', 2073)->assertJsonPath('price.proposal', null);

        // Transport 0.62 per unit: Kostprijs 21.35, proposal 85.40 while the price stays 82.92; margin on 21.35.
        Article::query()->whereKey($id)->update(['transport_cost_cents' => 62]);
        $this->getJson("/api/articles/{$id}")->assertOk()
            ->assertJsonPath('sale_price_cents', 8292)
            ->assertJsonPath('price.cost_cents', 2135)
            ->assertJsonPath('price.margin_cents', 6157)
            ->assertJsonPath('price.margin_pct', 74.3)
            ->assertJsonPath('price.proposal.proposed_cents', 8540)
            ->assertJsonPath('price.proposal.current_cents', 8292);
        $list = $this->getJson('/api/articles/price-proposals')->assertOk()->assertJsonPath('data.0.code', 'ATN')->assertJsonPath('data.0.cost_cents', 2135);
        $this->assertEqualsWithDelta(3.0, $list->json('data.0.difference_pct'), 0.001);
        $this->postJson('/api/articles/price-proposals/accept', ['ids' => [$id]])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame(8540, Article::query()->findOrFail($id)->sale_price_cents);
    }

    public function test_price_proposals_need_a_session_the_right_and_valid_ids(): void
    {
        $this->getJson('/api/articles/price-proposals')->assertUnauthorized();
        $this->postJson('/api/articles/price-proposals/accept', ['ids' => []])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->getJson('/api/articles/price-proposals')->assertForbidden();
        $this->postJson('/api/articles/price-proposals/dismiss', ['ids' => ['0193a1c2-7d4e-7f00-8a00-000000000001']])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson('/api/articles/price-proposals/accept', ['ids' => ['geen-id']])->assertUnprocessable()->assertJsonValidationErrors('ids.0');
        // An unknown id (or one of another organisation) changes nothing.
        $this->postJson('/api/articles/price-proposals/accept', ['ids' => ['0193a1c2-7d4e-7f00-8a00-000000000001']])->assertOk()->assertJsonPath('changed', 0);
    }

    public function test_settings_that_changed_after_the_page_loaded_are_not_overwritten(): void
    {
        // Melding: TAK-0525 (D-185).
        $this->actingAs(User::factory()->admin()->create());
        $first = $this->category('Beregening', 'Sproeiers');
        $second = $this->category('Vijver', 'Pompen');
        $version = $this->getJson('/api/articles/price-settings')->assertOk()->json('version');

        $saved = $this->putJson('/api/articles/price-settings', $this->settings(['version' => $version, 'categories' => [['id' => $first->id, 'factor' => 1.8]]]))->assertOk();
        $this->assertNotSame($version, $saved->json('version'));
        $mine = ['categories' => [['id' => $second->id, 'factor' => 1.6]]];
        $this->putJson('/api/articles/price-settings', $this->settings(['version' => $version, ...$mine]))->assertStatus(409)->assertJsonPath('code', 'changed');
        $this->assertSame('1.8000', $first->refresh()->price_factor);
        $this->putJson('/api/articles/price-settings', $this->settings(['version' => $saved->json('version'), ...$mine]))->assertOk();
        $this->assertNull($first->refresh()->price_factor);
    }
}
