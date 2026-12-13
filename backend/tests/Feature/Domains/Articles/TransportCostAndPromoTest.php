<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Webshop\ShopArticleTerms;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * The internal transport cost of an article (Melding: TAK-0007) and the promo status in the article list (Melding:
 * TAK-0013).
 */
final class TransportCostAndPromoTest extends TestCase
{
    use ArticleTestHelpers, RefreshDatabase, WebshopOn;

    public function test_transport_cost_is_saved_shown_and_kept_when_left_out(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput())->assertCreated());

        $this->putJson("/api/articles/{$id}", $this->articleInput(['transport_cost_cents' => -1]))
            ->assertUnprocessable()->assertJsonValidationErrors('transport_cost_cents');
        $this->putJson("/api/articles/{$id}", $this->articleInput(['transport_cost_cents' => 35]))
            ->assertOk()->assertJsonPath('transport_cost_cents', 35)->assertJsonPath('price.margin_pct', 49.9);
        // A caller without the field (the new-article dialog, the MCP tools) leaves it as it is.
        $this->putJson("/api/articles/{$id}", $this->articleInput(['name' => 'Andere naam']))->assertOk()->assertJsonPath('transport_cost_cents', 35);
        $this->putJson("/api/articles/{$id}", $this->articleInput(['transport_cost_cents' => null]))->assertOk()->assertJsonPath('transport_cost_cents', null);
    }

    public function test_list_shows_the_promo_status(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        Carbon::setTestNow('2026-07-01 12:00:00');
        $active = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-1']))->assertCreated());
        $planned = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-2']))->assertCreated());
        $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => 'A-3']))->assertCreated());

        $this->putJson("/api/webshop/articles/{$active}/terms", $this->terms(['kind' => 'pct', 'value' => -2000, 'from' => null, 'until' => '2026-07-31']))->assertOk()
            ->assertJsonPath('promo.status', 'actief');
        $this->putJson("/api/webshop/articles/{$planned}/terms", $this->terms(['kind' => 'amount', 'value' => 100, 'from' => '2026-08-01', 'until' => null]))->assertOk()
            ->assertJsonPath('promo.status', 'gepland');
        $this->assertSame(2, ShopArticleTerms::query()->count());

        $list = $this->getJson('/api/articles')->assertOk();
        $this->assertSame(['lowered' => true, 'status' => 'actief'], $list->json('data.0.promo'));
        $this->assertSame(['lowered' => false, 'status' => 'gepland'], $list->json('data.1.promo'));
        $this->assertNull($list->json('data.2.promo'));
    }

    /**
     * @param  array<string, mixed>|null  $promo
     * @return array<string, mixed>
     */
    private function terms(?array $promo): array
    {
        return ['published' => true, 'promo' => $promo, 'pack_size' => 1, 'min_qty' => 1, 'price_tiers' => []];
    }
}
