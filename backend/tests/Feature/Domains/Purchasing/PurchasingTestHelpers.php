<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\ArticleCostHistory;
use App\Domains\Purchasing\StockGateway;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Domains\Articles\ArticleTestHelpers;

/**
 * Builders for the purchasing tests: a user who may purchase (only Beheerder, ADR 0171) and one who receives, articles through the API and a fake stock.
 */
trait PurchasingTestHelpers
{
    use ArticleTestHelpers;

    private FakeStockGateway $stock;

    private function stockUser(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        return $user;
    }

    /** A picker who personally got Voorraad: bewerken, and so may book receipts. */
    private function receiver(string $name = 'Piet'): User
    {
        $user = User::factory()->withRole('picker')->withRightChanges(added: ['voorraad.bewerken'])->create(['name' => $name]);
        $this->actingAs($user);

        return $user;
    }

    /**
     * Binds a fake stock with these levels per article id.
     *
     * @param  array<string, array{on_hand: string, reserved: string, min_qty: string, reorder_qty: string|null}>  $levels
     */
    private function fakeStock(array $levels = []): FakeStockGateway
    {
        $this->stock = new FakeStockGateway($levels);
        $this->app->instance(StockGateway::class, $this->stock);

        return $this->stock;
    }

    /**
     * An article through the API; returns its id.
     *
     * @param  array<string, mixed>  $extra
     */
    private function article(string $code, array $extra = []): string
    {
        $id = $this->idOf($this->postJson('/api/articles', $this->articleInput(['code' => $code, 'name' => 'Artikel '.$code, ...$extra]))->assertCreated());
        // The starting price of the fixture is not a change under test: the price history tests count only what they do.
        ArticleCostHistory::query()->where('article_id', $id)->delete();

        return $id;
    }

    /**
     * Links suppliers to an article; the first is preferred.
     *
     * @param  list<array{0: Supplier, 1: int|null, 2?: int}>  $links  supplier, cost price, order quantity
     */
    private function link(string $articleId, array $links): void
    {
        $rows = [];
        foreach ($links as $index => $link) {
            $rows[] = ['supplier_id' => $link[0]->id, 'cost_price_cents' => $link[1], 'order_qty' => $link[2] ?? 1, 'preferred' => $index === 0];
        }
        $this->putJson("/api/articles/{$articleId}/suppliers", ['suppliers' => $rows])->assertOk();
    }

    /**
     * A new concept order; returns the answer.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return TestResponse<Response>
     */
    private function order(Supplier $supplier, array $lines): TestResponse
    {
        return $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => $lines])->assertCreated();
    }

    /**
     * A text value in a JSON answer.
     *
     * @param  TestResponse<Response>  $response
     */
    private function text(TestResponse $response, string $path): string
    {
        $value = $response->json($path);
        $this->assertIsString($value);

        return $value;
    }
}
