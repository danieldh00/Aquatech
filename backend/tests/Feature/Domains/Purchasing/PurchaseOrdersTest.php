<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\Article;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\RecordsApiContract;
use Tests\TestCase;

/**
 * Purchase orders: rights, the tenant, the status flow and receiving into stock.
 */
final class PurchaseOrdersTest extends TestCase
{
    use PurchasingTestHelpers, RecordsApiContract, RefreshDatabase;

    public function test_every_route_needs_login_and_the_right_voorraad(): void
    {
        $id = (string) Str::uuid7();
        $routes = [
            ['GET', '/api/purchasing/orders'], ['POST', '/api/purchasing/orders'], ['POST', '/api/purchasing/orders/received'],
            ['GET', "/api/purchasing/orders/{$id}"], ['PUT', "/api/purchasing/orders/{$id}"], ['DELETE', "/api/purchasing/orders/{$id}"],
            ['GET', "/api/purchasing/orders/{$id}/document"], ['POST', "/api/purchasing/orders/{$id}/document"],
            ['POST', "/api/purchasing/orders/{$id}/place"], ['POST', "/api/purchasing/orders/{$id}/receive"],
            ['POST', "/api/purchasing/orders/{$id}/close"], ['POST', "/api/purchasing/orders/{$id}/cancel"],
            ['GET', '/api/purchasing/proposal'], ['GET', '/api/purchasing/proposals'], ['POST', '/api/purchasing/proposals/refresh'],
            ['POST', '/api/purchasing/proposals/approve'], ['POST', '/api/purchasing/proposals/restore'], ['POST', "/api/purchasing/proposals/{$id}/dismiss"],
            ['GET', '/api/purchasing/price-lists/fields'], ['POST', "/api/purchasing/price-lists/{$id}/preview"], ['POST', "/api/purchasing/price-lists/{$id}/apply"],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
        $this->actingAs(User::factory()->withRole('planner')->create());
        $this->getJson('/api/purchasing/orders')->assertForbidden();
    }

    public function test_orders_of_another_organisation_are_not_found(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $order = $this->order($supplier, [['article_id' => $article, 'quantity' => '2']]);
        $foreign = $this->text($order, 'id');
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('purchase_order_lines')->where('order_id', $foreign)->update(['tenant_id' => $other->id]);
        DB::table('purchase_orders')->where('id', $foreign)->update(['tenant_id' => $other->id]);
        $unknown = (string) Str::uuid7();

        foreach ([$foreign, $unknown] as $id) {
            $this->getJson("/api/purchasing/orders/{$id}")->assertNotFound();
            $this->putJson("/api/purchasing/orders/{$id}", ['supplier_id' => $supplier->id, 'lines' => []])->assertNotFound();
            $this->deleteJson("/api/purchasing/orders/{$id}")->assertNotFound();
            $this->getJson("/api/purchasing/orders/{$id}/document")->assertNotFound();
            $this->postJson("/api/purchasing/orders/{$id}/document")->assertNotFound();
            $this->postJson("/api/purchasing/orders/{$id}/place")->assertNotFound();
            $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => []])->assertNotFound();
            $this->postJson("/api/purchasing/orders/{$id}/close")->assertNotFound();
            $this->postJson("/api/purchasing/orders/{$id}/cancel")->assertNotFound();
            $this->postJson("/api/purchasing/proposals/{$id}/dismiss")->assertNotFound();
        }
        $this->getJson('/api/purchasing/orders')->assertOk()->assertJsonPath('total', 0);

        // A supplier or article of another organisation cannot be used either.
        DB::table('suppliers')->where('id', $supplier->id)->update(['tenant_id' => $other->id]);
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => []])->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $this->postJson("/api/purchasing/price-lists/{$supplier->id}/preview", ['headers' => ['Artikelcode', 'Inkoopprijs'], 'rows' => [['A-1', '1,00']]])->assertNotFound();
    }

    public function test_an_order_exports_to_excel_for_the_supplier(): void
    {
        $this->getJson('/api/purchasing/orders/'.Str::uuid7().'/excel')->assertUnauthorized();
        $this->stockUser();
        $supplier = $this->supplier();
        $order = $this->order($supplier, [['article_id' => $this->article('A-1'), 'quantity' => '2']]);
        $id = $this->text($order, 'id');

        $response = $this->get("/api/purchasing/orders/{$id}/excel")->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('PK', (string) $response->getContent());
        $this->getJson('/api/purchasing/orders/'.Str::uuid7().'/excel')->assertNotFound();
    }

    public function test_wrong_input_is_refused_with_422(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');

        $this->postJson('/api/purchasing/orders', [])->assertUnprocessable()->assertJsonValidationErrors(['supplier_id', 'lines']);
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article, 'quantity' => '0']]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article, 'quantity' => '1.23456']]])
            ->assertUnprocessable()->assertJsonValidationErrors('lines.0.quantity');
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '1'], ['article_id' => $article, 'quantity' => '2'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('lines');
        $this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => (string) Str::uuid7(), 'quantity' => '1']]])
            ->assertUnprocessable();
        $this->getJson('/api/purchasing/orders?status=onzin')->assertUnprocessable()->assertJsonValidationErrors('status');
    }

    public function test_an_order_goes_from_concept_to_received_and_books_stock(): void
    {
        $stock = $this->fakeStock();
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $article = $this->article('A-1', ['price_mode' => 'factor', 'price_factor' => 2, 'cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1100]]);

        $order = $this->order($bosta, [['article_id' => $article, 'quantity' => '10']]);
        $order->assertJsonPath('status', 'concept')->assertJsonPath('lines.0.unit_cost_cents', 1100)->assertJsonPath('total_cents', 11000);
        $number = $this->text($order, 'number');
        $this->assertMatchesRegularExpression('/^IO\d{4}-0001$/', $number);
        $id = $this->text($order, 'id');
        $line = $this->text($order, 'lines.0.id');

        // Receiving a concept is refused; placing makes it ordered and no longer changeable.
        $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '1', 'seen' => '0']]])
            ->assertConflict()->assertJsonPath('code', 'status');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk()->assertJsonPath('status', 'besteld');
        $this->putJson("/api/purchasing/orders/{$id}", ['supplier_id' => $bosta->id, 'lines' => []])->assertConflict();
        $this->deleteJson("/api/purchasing/orders/{$id}")->assertConflict();

        // Part of it arrives; a stale screen or more than is open is refused.
        $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '4', 'seen' => '0']]])
            ->assertOk()->assertJsonPath('status', 'deels_ontvangen')->assertJsonPath('lines.0.open_quantity', '6');
        $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '4', 'seen' => '0']]])
            ->assertConflict()->assertJsonPath('code', 'changed');
        $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '7', 'seen' => '4']]])
            ->assertConflict()->assertJsonPath('code', 'over_received');
        $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $line, 'quantity' => '6', 'seen' => '4']]])
            ->assertOk()->assertJsonPath('status', 'ontvangen')->assertJsonPath('open_quantity', '0');

        $this->assertCount(2, $stock->receipts);
        $this->assertSame('inkoop:'.$number, $stock->receipts[0]['source']);
        $this->assertSame([['article_id' => $article, 'quantity' => '4', 'unit_cost_cents' => 1100]], $stock->receipts[0]['lines']);

        // The preferred supplier's price becomes the article cost price; the factor price waits as a proposal (Melding: TAK-0165).
        $fresh = Article::query()->findOrFail($article);
        $this->assertSame(1100, $fresh->cost_price_cents);
        $this->assertSame(2000, $fresh->sale_price_cents);
        $this->getJson("/api/articles/{$article}")->assertOk()->assertJsonPath('price.proposal.proposed_cents', 2200);
    }

    public function test_a_backup_supplier_never_changes_article_prices(): void
    {
        $this->fakeStock();
        $this->stockUser();
        $bosta = $this->supplier('Bosta');
        $rain = $this->supplier('Rain');
        $article = $this->article('A-1', ['price_mode' => 'factor', 'price_factor' => 2, 'cost_price_cents' => 1000]);
        $this->link($article, [[$bosta, 1000], [$rain, 1300]]);

        $order = $this->order($rain, [['article_id' => $article, 'quantity' => '2']]);
        $order->assertJsonPath('lines.0.unit_cost_cents', 1300)
            ->assertJsonPath('lines.0.backup.preferred_supplier_name', 'Bosta')
            ->assertJsonPath('lines.0.backup.extra_per_unit_cents', 300)
            ->assertJsonPath('lines.0.backup.extra_cents', 600);
        $id = $this->text($order, 'id');

        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        $this->postJson("/api/purchasing/orders/{$id}/receive", ['lines' => [['line_id' => $this->text($order, 'lines.0.id'), 'quantity' => '2', 'seen' => '0']]])->assertOk();

        $fresh = Article::query()->findOrFail($article);
        $this->assertSame(1000, $fresh->cost_price_cents);
        $this->assertSame(2000, $fresh->sale_price_cents);
    }

    public function test_a_receipt_books_into_the_real_stock_ledger(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');

        $number = $this->text($this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article, 'quantity' => '2.5', 'unit_cost_cents' => 500]]])
            ->assertCreated()->assertJsonPath('status', 'ontvangen'), 'number');

        $movement = StockMovement::query()->select(['kind', 'quantity', 'source'])->where('article_id', $article)->sole();
        $this->assertSame(StockMovement::RECEIPT, $movement->kind);
        $this->assertSame(25000, Quantity::fromDatabase($movement->quantity));
        $this->assertSame("inkoop:{$number}", $movement->source);
    }

    public function test_the_supplier_document_is_kept_with_the_order_and_replaced_by_a_new_one(): void
    {
        $this->fakeStock();
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $order = $this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article, 'quantity' => '2', 'unit_cost_cents' => 500]]])->assertCreated();
        $id = $this->text($order, 'id');
        $order->assertJsonPath('document', null);

        $this->postJson("/api/purchasing/orders/{$id}/document", ['file' => UploadedFile::fake()->createWithContent('x.pdf', 'geen pdf')])->assertUnprocessable()->assertJsonPath('code', 'invalid_file');
        $this->getJson("/api/purchasing/orders/{$id}/document")->assertNotFound();
        $this->postJson("/api/purchasing/orders/{$id}/document", ['file' => UploadedFile::fake()->createWithContent('actief.pdf', "%PDF-1.4\n<< /JavaScript (x) >>\n%%EOF")])->assertUnprocessable()->assertJsonPath('code', 'invalid_file');

        $pdf = "%PDF-1.4\nbevestiging\n%%EOF";
        $this->post("/api/purchasing/orders/{$id}/document", ['file' => UploadedFile::fake()->createWithContent('bevestiging.pdf', $pdf)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('document.size', strlen($pdf));
        $this->getJson("/api/purchasing/orders/{$id}")->assertOk()->assertJsonPath('document.size', strlen($pdf));
        $stored = DB::table('purchase_order_documents')->value('data');
        $this->assertIsString($stored);
        $this->assertNotSame($pdf, $stored);
        $response = $this->get("/api/purchasing/orders/{$id}/document")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame($pdf, $response->getContent());

        $this->post("/api/purchasing/orders/{$id}/document", ['file' => UploadedFile::fake()->createWithContent('nieuw.pdf', "%PDF-1.4\nfactuur\n%%EOF")], ['Accept' => 'application/json'])->assertCreated();
        $this->assertSame(1, DB::table('purchase_order_documents')->count());
    }

    public function test_a_receipt_creates_a_received_order_at_once(): void
    {
        $stock = $this->fakeStock();
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');

        $this->postJson('/api/purchasing/orders/received', [
            'supplier_id' => $supplier->id, 'supplier_reference' => 'PB-77', 'lines' => [['article_id' => $article, 'quantity' => '2.5', 'unit_cost_cents' => 480]],
        ])->assertCreated()->assertJsonPath('status', 'ontvangen')->assertJsonPath('origin', 'ontvangst')->assertJsonPath('supplier_reference', 'PB-77');
        $this->assertSame('2.5', $stock->receipts[0]['lines'][0]['quantity']);
        $this->assertSame(480, Article::query()->findOrFail($article)->cost_price_cents);
    }

    public function test_concepts_can_change_be_deleted_and_orders_cancelled_or_closed(): void
    {
        $stock = $this->fakeStock();
        $this->stockUser();
        $supplier = $this->supplier();
        $first = $this->article('A-1');
        $second = $this->article('B-2');

        $order = $this->text($this->order($supplier, [['article_id' => $first, 'quantity' => '1']]), 'id');
        $this->putJson("/api/purchasing/orders/{$order}", ['supplier_id' => $supplier->id, 'notes' => 'Spoed', 'lines' => [
            ['article_id' => $second, 'quantity' => '3', 'unit_cost_cents' => 250],
        ]])->assertOk()->assertJsonPath('notes', 'Spoed')->assertJsonPath('lines.0.code', 'B-2')->assertJsonPath('total_cents', 750);
        $this->getJson("/api/purchasing/orders/{$order}")->assertOk()->assertJsonCount(1, 'lines');
        $this->deleteJson("/api/purchasing/orders/{$order}")->assertNoContent();

        $cancelled = $this->text($this->order($supplier, [['article_id' => $first, 'quantity' => '1']]), 'id');
        $this->postJson("/api/purchasing/orders/{$cancelled}/place")->assertOk();
        $this->postJson("/api/purchasing/orders/{$cancelled}/cancel")->assertOk()->assertJsonPath('status', 'geannuleerd');

        $closedOrder = $this->order($supplier, [['article_id' => $first, 'quantity' => '5']]);
        $closed = $this->text($closedOrder, 'id');
        $this->postJson("/api/purchasing/orders/{$closed}/place")->assertOk();
        $this->postJson("/api/purchasing/orders/{$closed}/close")->assertConflict();
        $this->postJson("/api/purchasing/orders/{$closed}/receive", ['lines' => [['line_id' => $this->text($closedOrder, 'lines.0.id'), 'quantity' => '2', 'seen' => '0']]])->assertOk();
        $this->postJson("/api/purchasing/orders/{$closed}/cancel")->assertConflict();
        $this->postJson("/api/purchasing/orders/{$closed}/close")->assertOk()->assertJsonPath('status', 'ontvangen');
        $this->assertCount(1, $stock->receipts);

        $this->getJson('/api/purchasing/orders?status=geannuleerd')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/purchasing/orders?q=IO')->assertOk()->assertJsonPath('total', 2);
    }

    public function test_contract_of_a_new_order_and_a_direct_receipt(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $lines = [['article_id' => $this->article('A-1'), 'quantity' => '2.5', 'unit_cost_cents' => 500]];

        $this->assertContract('purchase-order-created', $this->order($supplier, $lines));
        $this->assertContract('purchase-order-received', $this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => $lines, 'freight_cents' => 100])->assertCreated());
    }

    /** The answer got lost and the user saves again (Melding: TAK-0380). */
    public function test_a_repeated_order_or_receipt_with_the_same_key_is_booked_once(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $body = ['supplier_id' => $supplier->id, 'lines' => [['article_id' => $article, 'quantity' => '4', 'unit_cost_cents' => 500]]];
        $headers = ['Idempotency-Key' => 'inkoop-poging-1'];

        $order = $this->text($this->postJson('/api/purchasing/orders', $body, $headers)->assertCreated(), 'id');
        $this->postJson('/api/purchasing/orders', $body, $headers)->assertCreated()->assertJsonPath('id', $order);
        $this->assertDatabaseCount('purchase_orders', 1);

        // The key belongs to one route: the receipt is its own booking.
        $receipt = $this->postJson('/api/purchasing/orders/received', $body, $headers)->assertCreated();
        $again = $this->postJson('/api/purchasing/orders/received', $body, $headers)->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame($receipt->json(), $again->json());
        $this->assertDatabaseCount('purchase_orders', 2);
        $this->assertSame(1, StockMovement::query()->where('article_id', $article)->count());

        // Changed after the lost answer: refused, not booked a second time. Freight counts as content too.
        $this->postJson('/api/purchasing/orders/received', [...$body, 'freight_cents' => 900], $headers)->assertConflict()->assertJsonPath('code', 'idempotency_mismatch');
        $this->assertDatabaseCount('purchase_orders', 2);
        // A refused request is not remembered: after the correction the same form books.
        $this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id], ['Idempotency-Key' => 'inkoop-poging-2'])->assertUnprocessable();
        $this->postJson('/api/purchasing/orders/received', $body, ['Idempotency-Key' => 'inkoop-poging-2'])->assertCreated();
        $this->assertDatabaseCount('purchase_orders', 3);
    }
}
