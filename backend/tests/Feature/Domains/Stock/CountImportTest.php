<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Audit\AuditEntry;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CountImportTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_rows_are_validated(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());

        $this->postJson('/api/stock/count-import', [])->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->postJson('/api/stock/count-import', ['rows' => 'geen lijst'])->assertUnprocessable()->assertJsonValidationErrors('rows');
    }

    public function test_preview_books_nothing_and_reports_per_article(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->article('A.1');
        $this->article('B.1');

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'a.1', 'counted' => '4', 'cost_price' => '1,25'],
            ['code' => 'B.1', 'counted' => 'veel'],
            ['code' => 'ONBEKEND', 'counted' => '1'],
        ]])->assertOk()
            ->assertJsonPath('counts.wijzigt', 1)->assertJsonPath('counts.fout', 2)
            ->assertJsonPath('rows.0.code', 'A.1')->assertJsonPath('rows.0.status', 'wijzigt');
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_apply_refuses_errors_unless_skipped_and_books_the_good_articles(): void
    {
        $user = User::factory()->withRole('installateur')->create();
        $this->actingAs($user);
        $first = $this->article('A.1', 100);
        $this->article('B.1');
        $rows = [
            ['code' => 'A.1', 'counted' => '4', 'cost_price' => '1,25'],
            ['code' => 'B.1', 'counted' => '-1'],
        ];

        $this->postJson('/api/stock/count-import', ['rows' => $rows, 'apply' => true])->assertStatus(409)->assertJsonPath('code', 'has_errors');
        $this->assertSame(0, StockMovement::query()->count());

        $this->postJson('/api/stock/count-import', ['rows' => $rows, 'apply' => true, 'skip_errors' => true])
            ->assertOk()->assertJsonPath('updated', 1)->assertJsonPath('skipped', 1);
        $this->getJson("/api/stock/articles/{$first->id}")->assertOk()->assertJsonPath('on_hand', '4')->assertJsonPath('value_cents', 500);
        $this->assertSame(125, $first->refresh()->cost_price_cents);
        $this->assertTrue(AuditEntry::query()->where('event', 'stock.count_import')->where('user_id', $user->id)->exists());
    }

    public function test_several_lines_of_one_article_replace_the_layers(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article('A.1', 100);
        $this->receive($article, '1');

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'A.1', 'counted' => '2', 'cost_price' => '2,00', 'date' => '01-03-2026'],
            ['code' => 'A.1', 'counted' => '3', 'cost_price' => '1,00', 'date' => '2026-01-15'],
        ], 'apply' => true])->assertOk()->assertJsonPath('updated', 1);

        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '5')->assertJsonPath('value_cents', 700)
            ->assertJsonPath('layers.0.unit_cost_cents', 100)->assertJsonPath('layers.1.unit_cost_cents', 200);
        $this->assertSame(2, StockLayer::query()->where('article_id', $article->id)->where('remaining', '>', 0)->count());
        $this->assertSame(100, $article->refresh()->cost_price_cents);
    }

    public function test_a_code_and_an_old_number_of_one_article_are_one_article(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $article = $this->article('A.1', 100);
        $article->aliases()->create(['alias' => 'OUD-1', 'kind' => 'oud']);

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'A.1', 'counted' => '2'],
            ['code' => 'oud-1', 'counted' => '3'],
        ]])->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.code', 'A.1');

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'A.1', 'counted' => '2'],
            ['code' => 'oud-1', 'counted' => '3'],
        ], 'apply' => true])->assertOk()->assertJsonPath('updated', 1);

        $this->assertSame(1, StockMovement::query()->where('article_id', $article->id)->count());
        $this->getJson("/api/stock/articles/{$article->id}")->assertOk()->assertJsonPath('on_hand', '5');
    }

    public function test_a_price_with_a_point_and_three_digits_gets_a_warning(): void
    {
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->article('A.1');

        $this->postJson('/api/stock/count-import', ['rows' => [
            ['code' => 'A.1', 'counted' => '1', 'cost_price' => '1.234'],
        ]])->assertOk()->assertJsonPath('rows.0.status', 'wijzigt')->assertJsonCount(1, 'rows.0.warnings');
    }
}
