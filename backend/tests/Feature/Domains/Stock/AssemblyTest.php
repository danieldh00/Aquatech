<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Articles\Composition\ArticleComponent;
use App\Domains\Audit\AuditEntry;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLevel;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Making pieces of a composed product from its parts and taking them apart (ADR 0174, Melding: TAK-0373).
 */
final class AssemblyTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    /**
     * SET = 2 × A + 0,5 × B. A lies in two layers: 4 at 1,00 and 6 at 2,00; B: 10 at 3,00.
     *
     * @return array{set: Article, a: Article, b: Article}
     */
    private function set(): array
    {
        $this->actingAs(User::factory()->admin()->create());
        $a = $this->article('A', 100);
        $b = $this->article('B', 300);
        $set = $this->article('SET', null);
        foreach ([[$a, '2'], [$b, '0.5']] as $index => [$part, $quantity]) {
            (new ArticleComponent)->forceFill(['article_id' => $set->id, 'component_id' => $part->id, 'quantity' => $quantity, 'sort' => $index + 1])->save();
        }
        $this->receive($a, '4', 100);
        $this->receive($a, '6', 200);
        $this->receive($b, '10', 300);

        return ['set' => $set, 'a' => $a, 'b' => $b];
    }

    private function onHand(Article $article): float
    {
        return (float) (StockLevel::query()->where('article_id', $article->id)->first()->on_hand ?? 0);
    }

    public function test_routes_need_login_the_right_and_an_article(): void
    {
        $url = '/api/stock/articles/'.Str::uuid7().'/assemblies';
        $this->postJson($url, ['action' => 'samenstellen', 'quantity' => 1])->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        $this->postJson($url, ['action' => 'samenstellen', 'quantity' => 1])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->postJson($url, ['action' => 'samenstellen', 'quantity' => 1])->assertNotFound();
    }

    public function test_assembling_takes_the_parts_and_values_the_pieces_at_their_layers(): void
    {
        ['set' => $set, 'a' => $a, 'b' => $b] = $this->set();

        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'samenstellen', 'quantity' => 3, 'note' => 'voor de beurs'])->assertNoContent();

        $this->assertSame([3.0, 4.0, 8.5], [$this->onHand($set), $this->onHand($a), $this->onHand($b)]);
        // A: 4 × 1,00 + 2 × 2,00 = 8,00; B: 1,5 × 3,00 = 4,50; together 12,50 for 3 pieces.
        $this->assertSame(417, StockLayer::query()->where('article_id', $set->id)->sole()->unit_cost_cents);
        $this->assertSame(3, StockMovement::query()->where('kind', StockMovement::ASSEMBLY)->count());
        $this->assertTrue(AuditEntry::query()->where('event', 'stock.assembled')->exists());

        // 4 A left makes 2, B could do 17.
        $this->getJson("/api/stock/articles/{$set->id}")->assertOk()
            ->assertJsonPath('assembly.makeable', 2)->assertJsonPath('assembly.total', 5)->assertJsonPath('assembly.limited_by', 'A');
        $this->getJson("/api/stock/articles/{$a->id}")->assertOk()->assertJsonPath('assembly', null);
    }

    public function test_taking_apart_brings_the_parts_back_with_the_value_of_the_pieces(): void
    {
        ['set' => $set, 'a' => $a, 'b' => $b] = $this->set();
        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'samenstellen', 'quantity' => 3])->assertNoContent();

        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'uit_elkaar', 'quantity' => 1])->assertNoContent();
        $this->assertSame([2.0, 6.0, 9.0], [$this->onHand($set), $this->onHand($a), $this->onHand($b)]);

        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'uit_elkaar', 'quantity' => 3])
            ->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        $this->assertSame(2.0, $this->onHand($set));
    }

    public function test_too_few_parts_or_a_normal_article_is_refused_and_books_nothing(): void
    {
        ['set' => $set, 'a' => $a] = $this->set();

        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'samenstellen', 'quantity' => 6])->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        $this->postJson("/api/stock/articles/{$a->id}/assemblies", ['action' => 'samenstellen', 'quantity' => 1])->assertUnprocessable();
        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'samenstellen', 'quantity' => 1.5])->assertUnprocessable();
        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'iets', 'quantity' => 1])->assertUnprocessable();
        $this->assertSame(10.0, $this->onHand($a));
        $this->assertSame(0, StockMovement::query()->where('kind', StockMovement::ASSEMBLY)->count());
    }

    public function test_a_count_or_correction_never_touches_the_parts(): void
    {
        ['set' => $set, 'a' => $a, 'b' => $b] = $this->set();

        $this->postJson("/api/stock/articles/{$set->id}/movements", ['kind' => 'telling', 'quantity' => '4'])->assertCreated();
        $this->postJson("/api/stock/articles/{$set->id}/movements", ['kind' => 'correctie', 'quantity' => '-6', 'note' => 'kapot'])->assertCreated();

        $this->assertSame([-2.0, 10.0, 10.0], [$this->onHand($set), $this->onHand($a), $this->onHand($b)]);
    }

    public function test_a_part_that_is_not_kept_in_stock_never_limits_or_moves(): void
    {
        ['set' => $set, 'b' => $b] = $this->set();
        $b->forceFill(['stock_managed' => false])->save();

        $this->postJson("/api/stock/articles/{$set->id}/assemblies", ['action' => 'samenstellen', 'quantity' => 5])->assertNoContent();
        $this->assertSame(10.0, $this->onHand($b));
        $this->assertSame(5.0, $this->onHand($set));
    }

    public function test_the_same_client_key_assembles_once(): void
    {
        ['set' => $set, 'a' => $a] = $this->set();
        $url = '/api/stock/articles/'.$set->id.'/assemblies';
        $body = ['action' => 'samenstellen', 'quantity' => 2, 'client_id' => (string) Str::uuid7()];

        $this->postJson($url, $body)->assertNoContent();
        $this->postJson($url, $body)->assertNoContent();
        $this->assertSame([2.0, 6.0], [$this->onHand($set), $this->onHand($a)]);

        $this->postJson($url, [...$body, 'action' => 'uit_elkaar', 'client_id' => (string) Str::uuid7()])->assertNoContent();
        $this->assertSame([0.0, 10.0], [$this->onHand($set), $this->onHand($a)]);
    }
}
