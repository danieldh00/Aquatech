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

        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson('/api/articles/price-settings')->assertForbidden();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/articles/price-settings')->assertOk()->assertJsonPath('rounding_mode', 'cent');
        $this->putJson('/api/articles/price-settings', $this->settings())->assertForbidden();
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
        $this->actingAs(User::factory()->withRole('picker')->create());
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

    public function test_the_most_specific_factor_wins_and_prices_follow_at_once(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);
        $category = $this->category();
        $supplier = $this->supplier('Bosta');

        $plain = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'P', 'price_mode' => 'factor', 'cost_price_cents' => 1000, 'category_id' => $category->id])));
        $own = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'O', 'price_mode' => 'factor', 'cost_price_cents' => 1000, 'price_factor' => 3])));
        $fixed = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'F', 'cost_price_cents' => 1000, 'sale_price_cents' => 1234])));
        $this->assertSame(3000, Article::query()->findOrFail($own)->sale_price_cents);

        $this->putJson('/api/articles/price-settings', $this->settings(['rounding_mode' => 'x.95']))->assertOk()->assertJsonPath('factor_articles', 2);
        $this->assertSame(1995, Article::query()->findOrFail($plain)->sale_price_cents);
        $this->assertSame(2995, Article::query()->findOrFail($own)->sale_price_cents);
        $this->assertSame(1234, Article::query()->findOrFail($fixed)->sale_price_cents);

        $this->putJson('/api/articles/price-settings', $this->settings(['categories' => [['id' => $category->id, 'factor' => 2.5]]]))->assertOk();
        $this->assertSame(2500, Article::query()->findOrFail($plain)->sale_price_cents);

        // The preferred supplier comes before the category.
        $this->putJson('/api/articles/price-settings', $this->settings([
            'categories' => [['id' => $category->id, 'factor' => 2.5]],
            'suppliers' => [['id' => $supplier->id, 'factor' => 1.5]],
        ]))->assertOk();
        $this->putJson("/api/articles/{$plain}/suppliers", ['suppliers' => [['supplier_id' => $supplier->id, 'preferred' => true]]])
            ->assertOk()->assertJsonPath('sale_price_cents', 1500)->assertJsonPath('price.source', 'leverancier');

        // A new cost price is followed at once.
        $this->putJson("/api/articles/{$plain}", $this->articleInput(['code' => 'P', 'price_mode' => 'factor', 'cost_price_cents' => 2000, 'category_id' => $category->id]))
            ->assertOk()->assertJsonPath('sale_price_cents', 3000);
        $this->assertTrue(AuditEntry::query()->where('event', 'articles.price_automatic')->where('context->article', 'P')->exists());
    }
}
