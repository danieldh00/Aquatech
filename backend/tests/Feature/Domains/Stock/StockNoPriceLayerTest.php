<?php

namespace Tests\Feature\Domains\Stock;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An article whose only FIFO layer has no purchase price (imported stock): opening it and booking movements must work.
 */
final class StockNoPriceLayerTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_article_with_a_layer_without_price_opens_and_books(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article('ATN.PF230V13A', null);
        $this->receive($article, '16');

        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('layers.0.unit_cost_cents', null);
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'afboeking', 'quantity' => '1'])->assertCreated();
        $this->postJson("/api/stock/articles/{$article->id}/movements", ['kind' => 'ontvangst', 'quantity' => '2'])->assertCreated();
        $this->getJson('/api/stock?search=atn')->assertOk();
    }
}
