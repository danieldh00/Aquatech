<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Stock\StockLayer;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\TestCase;

/**
 * Goods received without a purchase order in the orderpick app, and the freight per line on the slip
 * (Melding: TAK-0093): rights, scan lookup, booking without prices in the answer, freight and cost per line.
 */
final class DirectReceiptTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    public function test_every_route_needs_login_and_the_right_voorraad(): void
    {
        $routes = [['GET', '/api/orderpick/receipts/direct/suppliers'], ['GET', '/api/orderpick/receipts/direct/article?code=A'], ['POST', '/api/orderpick/receipts/direct']];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_a_picker_receives_without_order_and_sees_no_prices(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->withRightChanges(added: ['voorraad.bewerken'])->create());
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $archived = Supplier::query()->create(['name' => 'Oud']);
        $archived->forceFill(['archived_at' => now()])->save();
        $article = $this->article('KBI.20.12', 100, ['ean' => '4006381333931']);

        $suppliers = $this->getJson('/api/orderpick/receipts/direct/suppliers')->assertOk();
        /** @var list<array<string, string>> $listed */
        $listed = $suppliers->json('data');
        $this->assertSame([$supplier->id], array_column($listed, 'id'));
        $this->assertNotContains($archived->id, array_column($listed, 'id'));

        $this->getJson('/api/orderpick/receipts/direct/article?code=4006381333931')->assertOk()->assertJsonPath('article.id', $article->id);
        $this->getJson('/api/orderpick/receipts/direct/article?code=kbi.20.12')->assertOk()->assertJsonPath('article.code', 'KBI.20.12');
        $this->getJson('/api/orderpick/receipts/direct/article?code=NOPE')->assertOk()->assertJsonPath('article', null);

        $answer = $this->postJson('/api/orderpick/receipts/direct', [
            'supplier_id' => $supplier->id, 'supplier_reference' => 'PB-77', 'lines' => [['article_id' => $article->id, 'quantity' => '12']],
        ])->assertCreated()->assertJsonPath('pieces', '12')->assertJsonPath('lines', 1);
        $this->assertStringNotContainsString('cost', (string) $answer->getContent());

        $order = PurchaseOrder::query()->where('number', $answer->json('number'))->firstOrFail();
        $this->assertSame('ontvangst', $order->origin);
        $this->assertSame('PB-77', $order->supplier_reference);
        $this->assertSame(1, StockLayer::query()->where('article_id', $article->id)->where('source', 'ontvangst')->count());

        // The same request twice (retry, double tap) books once and returns the first answer.
        $headers = ['Idempotency-Key' => 'abcdef12-3456'];
        $body = ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article->id, 'quantity' => '5']]];
        $first = $this->postJson('/api/orderpick/receipts/direct', $body, $headers)->assertCreated();
        $again = $this->postJson('/api/orderpick/receipts/direct', $body, $headers)->assertOk();
        $this->assertSame($first->json('number'), $again->json('number'));
        $this->assertSame(2, PurchaseOrder::query()->count());

        // A group, an archived article or another supplier is refused.
        $group = $this->article('GRP.1', 100, ['is_group' => true])->id;
        $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $group, 'quantity' => '1']]])->assertUnprocessable();
        $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => $archived->id, 'lines' => [['article_id' => $article->id, 'quantity' => '1']]])->assertUnprocessable();
        $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article->id, 'quantity' => '0']]])->assertUnprocessable();
        $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => $supplier->id, 'lines' => []])->assertUnprocessable();
        $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => (string) Str::uuid7(), 'lines' => [['article_id' => $article->id, 'quantity' => '1']]])->assertStatus(422);
    }

    public function test_another_tenants_supplier_and_article_are_not_found(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->withRightChanges(added: ['voorraad.bewerken'])->create());
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $article = $this->article('TEN.1', 100, ['ean' => '4006381333948']);
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('suppliers')->where('id', $supplier->id)->update(['tenant_id' => $other->id]);
        DB::table('articles')->where('id', $article->id)->update(['tenant_id' => $other->id]);

        $this->getJson('/api/orderpick/receipts/direct/suppliers')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/orderpick/receipts/direct/article?code=4006381333948')->assertOk()->assertJsonPath('article', null);
        $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article->id, 'quantity' => '1']]])->assertUnprocessable();
    }

    public function test_the_same_key_with_other_lines_says_which_receipt_was_booked(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->withRightChanges(added: ['voorraad.bewerken'])->create());
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $article = $this->article('KEY.1', 100);
        $headers = ['Idempotency-Key' => 'key-abcdef-1'];

        $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article->id, 'quantity' => '2']]], $headers)->assertCreated();
        $number = PurchaseOrder::query()->sole()->number;
        $this->postJson('/api/orderpick/receipts/direct', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article->id, 'quantity' => '3']]], $headers)->assertConflict()
            ->assertJsonPath('code', 'already_booked')->assertJsonPath('number', $number)->assertJsonPath('message', 'De vorige ontvangst is al geboekt als '.$number.'.')
            ->assertJsonPath('lines', [['article_id' => $article->id, 'quantity' => '2']]);
        $this->assertSame(1, PurchaseOrder::query()->count());
    }

    public function test_the_received_slip_shows_freight_and_cost_per_line(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $article = $this->article('KBI.20.12', 100);
        $other = $this->article('PE.32', 100);
        $id = $this->postJson('/api/purchasing/orders/received', [
            'supplier_id' => $supplier->id,
            'lines' => [['article_id' => $article->id, 'quantity' => '10', 'unit_cost_cents' => 100], ['article_id' => $other->id, 'quantity' => '10', 'unit_cost_cents' => 100]],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);

        $this->postJson("/api/purchasing/orders/{$id}/freight-invoices", ['amount_cents' => 400, 'invoice_number' => 'F-1'])->assertCreated();

        $detail = $this->getJson("/api/purchasing/orders/{$id}")->assertOk();
        /** @var list<array<string, int|null>> $lines */
        $lines = $detail->json('lines');
        $this->assertSame(400, (int) array_sum(array_column($lines, 'freight_cents')));
        foreach ($lines as $line) {
            // Cost per unit: 100 purchase plus a tenth of the freight share (10 pieces per line).
            $this->assertSame(100 + (int) round((int) $line['freight_cents'] / 10), $line['cost_incl_freight_cents']);
        }
    }

    public function test_an_unknown_price_stays_unknown(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $supplier = Supplier::query()->create(['name' => 'Bosta']);
        $unpriced = $this->article('NOP.1', null);
        $id = $this->postJson('/api/purchasing/orders/received', [
            'supplier_id' => $supplier->id,
            'lines' => [
                ['article_id' => $unpriced->id, 'quantity' => '4'],
            ],
        ])->assertCreated()->json('id');
        $this->assertIsString($id);

        /** @var list<array<string, int|null>> $lines */
        $lines = $this->getJson("/api/purchasing/orders/{$id}")->assertOk()->json('lines');
        foreach ($lines as $line) {
            $this->assertNull($line['cost_incl_freight_cents']);
        }
    }
}
