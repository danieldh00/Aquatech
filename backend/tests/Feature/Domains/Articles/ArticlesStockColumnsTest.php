<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockReservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\OrderRows;
use Tests\TestCase;

final class ArticlesStockColumnsTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase, StockTestHelpers;

    public function test_the_list_shows_stock_of_a_stock_managed_article_and_null_for_the_rest(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $managed = $this->article('A.1', 100, ['stock_managed' => true]);
        $this->article('B.1', 100, ['stock_managed' => false]);
        $this->receive($managed, '12');
        StockLevel::query()->where('article_id', $managed->id)->update(['min_qty' => '20', 'location' => 'A1']);

        $this->getJson('/api/articles')->assertOk()
            ->assertJsonPath('data.0.stock.on_hand', '12')
            ->assertJsonPath('data.0.stock.location', 'A1')
            ->assertJsonPath('data.0.stock.below_minimum', true)
            ->assertJsonPath('data.1.stock', null);
    }

    public function test_reserved_quantity_lowers_available_and_can_put_the_article_under_its_minimum(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article('A.1', 100, ['stock_managed' => true]);
        $this->receive($article, '12');
        StockLevel::query()->where('article_id', $article->id)->update(['min_qty' => '10']);
        StockReservation::query()->create(['article_id' => $article->id, 'work_order_id' => $this->workOrderRow(), 'quantity' => '5']);

        $this->getJson('/api/articles')->assertOk()
            ->assertJsonPath('data.0.stock.reserved', '5')
            ->assertJsonPath('data.0.stock.available', '7')
            ->assertJsonPath('data.0.stock.below_minimum', true);
    }

    public function test_a_group_sums_its_sub_articles_and_the_list_shows_orders_value_and_group_filter(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $group = $this->article('G.1', 0, ['is_group' => true, 'stock_managed' => false]);
        $first = $this->article('G.1.1', 100, ['group_id' => $group->id, 'stock_managed' => true, 'cost_price_cents' => 50]);
        $second = $this->article('G.1.2', 100, ['group_id' => $group->id, 'stock_managed' => true, 'cost_price_cents' => 50]);
        $this->receive($first, '4');
        $this->receive($second, '6');
        $shared = $this->workOrderRow();
        StockReservation::query()->create(['article_id' => $first->id, 'work_order_id' => $shared, 'quantity' => '1']);
        StockReservation::query()->create(['article_id' => $second->id, 'work_order_id' => $shared, 'quantity' => '2']);
        StockReservation::query()->create(['article_id' => $second->id, 'work_order_id' => $this->workOrderRow(), 'quantity' => '1']);

        $this->getJson('/api/articles')->assertOk()
            ->assertJsonPath('data.0.code', 'G.1')
            ->assertJsonPath('data.0.stock.on_hand', '10')
            ->assertJsonPath('data.0.stock.reserved', '4')
            ->assertJsonPath('data.0.stock.available', '6')
            ->assertJsonPath('data.0.stock.orders', 2)
            ->assertJsonPath('data.0.shop_published', false);

        $this->getJson("/api/articles?group={$group->id}")->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.stock.orders', 1)->assertJsonPath('data.0.stock.on_hand', '4');
    }
}
