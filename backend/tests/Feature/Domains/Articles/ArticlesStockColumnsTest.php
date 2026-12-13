<?php

namespace Tests\Feature\Domains\Articles;

use App\Domains\Stock\StockLevel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

final class ArticlesStockColumnsTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_the_list_shows_stock_of_a_stock_managed_article_and_null_for_the_rest(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $managed = $this->article('A.1', 100, ['stock_managed' => true]);
        $this->article('B.1', 100, ['stock_managed' => false]);
        $this->receive($managed, '12');
        StockLevel::query()->where('article_id', $managed->id)->update(['min_qty' => '20', 'location' => 'A1']);

        $rows = $this->getJson('/api/articles')->assertOk()->json('data');

        $this->assertSame('12', $rows[0]['stock']['on_hand']);
        $this->assertSame('A1', $rows[0]['stock']['location']);
        $this->assertTrue($rows[0]['stock']['below_minimum']);
        $this->assertNull($rows[1]['stock']);
    }
}
