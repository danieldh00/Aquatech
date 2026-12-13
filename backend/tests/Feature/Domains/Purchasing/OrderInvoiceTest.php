<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleSupplier;
use App\Domains\Purchasing\Documents\OrderDocumentReader;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Settings\Settings;
use App\Domains\Stock\StockCostEntry;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * A later invoice on a received order (Melding: TAK-0021): reading compares per line in quantity and price without
 * changing anything; applying puts confirmed prices through on the order line, the remaining stock (what was issued
 * keeps its cost) and the purchase price of the article.
 */
final class OrderInvoiceTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /** @var array<mixed> */
    public array $answer = [];

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(OrderDocumentReader::class, new class($test) implements OrderDocumentReader
        {
            public function __construct(private readonly OrderInvoiceTest $test) {}

            public function read(string $apiKey, string $model, string $pdfBase64): array
            {
                return ['answer' => $this->test->answer, 'model' => $model];
            }
        });
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);
    }

    /** @return TestResponse<Response> */
    private function readInvoice(string $orderId, string $content = "%PDF-1.4\n"): TestResponse
    {
        return $this->post("/api/purchasing/orders/{$orderId}/invoice/read", ['file' => UploadedFile::fake()->createWithContent('factuur.pdf', $content)], ['Accept' => 'application/json']);
    }

    /**
     * A received order of 10 × A (€ 5,00) and 2 × B (€ 3,00) from a supplier that calls A "A-SKU".
     *
     * @return array{order: string, supplier: Supplier, first: string, second: string}
     */
    private function received(): array
    {
        $supplier = $this->supplier();
        $first = $this->article('A-1');
        $second = $this->article('B-2');
        $this->link($first, [[$supplier, 500]]);
        ArticleSupplier::query()->where('article_id', $first)->update(['supplier_sku' => 'A-SKU']);
        $order = $this->text($this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $first, 'quantity' => '10', 'unit_cost_cents' => 500],
            ['article_id' => $second, 'quantity' => '2', 'unit_cost_cents' => 300],
        ]])->assertCreated(), 'id');

        return ['order' => $order, 'supplier' => $supplier, 'first' => $first, 'second' => $second];
    }

    public function test_rights_status_and_other_tenant_are_checked(): void
    {
        $id = '00000000-0000-4000-8000-000000000001';
        $this->readInvoice($id)->assertUnauthorized();
        $this->postJson("/api/purchasing/orders/{$id}/invoice/apply", [])->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->readInvoice($id)->assertForbidden();
        $this->postJson("/api/purchasing/orders/{$id}/invoice/apply", [])->assertForbidden();

        $this->stockUser();
        $made = $this->received();
        $this->postJson("/api/purchasing/orders/{$made['order']}/invoice/apply", ['lines' => [['line_id' => 'x', 'unit_cost_cents' => -1]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['lines.0.line_id', 'lines.0.unit_cost_cents']);
        $this->postJson("/api/purchasing/orders/{$made['order']}/invoice/apply", ['lines' => [['line_id' => $id, 'unit_cost_cents' => 100]]])
            ->assertStatus(409)->assertJsonPath('code', 'unknown_line');
        $this->readInvoice($made['order'], 'geen pdf')->assertUnprocessable()->assertJsonPath('code', 'invalid_file');

        $concept = $this->text($this->order($made['supplier'], [['article_id' => $made['first'], 'quantity' => '1']]), 'id');
        $this->readInvoice($concept)->assertStatus(409)->assertJsonPath('code', 'not_received');
        $line = PurchaseOrderLine::query()->where('order_id', $concept)->sole();
        $this->postJson("/api/purchasing/orders/{$concept}/invoice/apply", ['lines' => [['line_id' => $line->id, 'unit_cost_cents' => 100]]])
            ->assertStatus(409)->assertJsonPath('code', 'not_received');

        DB::table('purchase_orders')->where('id', $made['order'])->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->readInvoice($made['order'])->assertNotFound();
        $this->postJson("/api/purchasing/orders/{$made['order']}/invoice/apply", ['lines' => [['line_id' => $id, 'unit_cost_cents' => 100]]])->assertNotFound();
    }

    public function test_reading_shows_the_differences_and_changes_nothing(): void
    {
        $this->stockUser();
        $made = $this->received();
        $this->answer = [
            'kind' => 'factuur', 'supplier_name' => 'Een heel andere naam', 'document_number' => 'F-9001', 'document_date' => '2026-12-10', 'freight_amount' => 12.5,
            'lines' => [
                ['supplier_sku' => 'A-SKU', 'ean' => null, 'description' => 'Artikel A', 'quantity' => 10, 'unit' => 'st', 'unit_price' => 6.0, 'discount_pct' => null],
                ['supplier_sku' => 'B-2', 'ean' => null, 'description' => 'Artikel B', 'quantity' => 3, 'unit' => 'st', 'unit_price' => 3.0, 'discount_pct' => null],
                ['supplier_sku' => 'ONBEKEND', 'ean' => null, 'description' => 'Iets anders', 'quantity' => 1, 'unit' => null, 'unit_price' => 1.0, 'discount_pct' => null],
            ],
        ];

        /** @var array{rows: list<array<string, mixed>>, unmatched: list<array<string, mixed>>, missing: list<mixed>, extra: list<mixed>} $comparison */
        $comparison = $this->readInvoice($made['order'])->assertOk()->assertJsonPath('comparison.document_number', 'F-9001')
            ->assertJsonPath('comparison.freight_cents', 1250)->json('comparison');

        $this->assertSame([
            ['code' => 'A-1', 'match' => 'sure', 'booked_quantity' => '10', 'document_quantity' => '10', 'quantity_diff' => '0', 'booked_cost_cents' => 500, 'document_cost_cents' => 600, 'cost_diff_cents' => 100],
            ['code' => 'B-2', 'match' => 'sure', 'booked_quantity' => '2', 'document_quantity' => '3', 'quantity_diff' => '1', 'booked_cost_cents' => 300, 'document_cost_cents' => 300, 'cost_diff_cents' => 0],
        ], array_map(fn (array $row): array => array_intersect_key($row, array_flip(['code', 'match', 'booked_quantity', 'document_quantity', 'quantity_diff', 'booked_cost_cents', 'document_cost_cents', 'cost_diff_cents'])), $comparison['rows']));
        $this->assertSame('ONBEKEND', $comparison['unmatched'][0]['supplier_sku']);
        $this->assertSame([], $comparison['missing']);
        $this->assertSame([], $comparison['extra']);
        $this->assertSame(500, PurchaseOrderLine::query()->where('article_id', $made['first'])->sole()->unit_cost_cents);
    }

    public function test_applying_updates_line_remaining_stock_and_article_but_not_what_was_issued(): void
    {
        $user = $this->stockUser();
        $made = $this->received();
        app(StockLedger::class)->book($made['first'], -40000, StockMovement::ISSUE, 'test', '', $user);
        $line = PurchaseOrderLine::query()->where('article_id', $made['first'])->sole();

        $this->postJson("/api/purchasing/orders/{$made['order']}/invoice/apply", ['document_number' => 'F-9001', 'lines' => [['line_id' => $line->id, 'unit_cost_cents' => 600]]])
            ->assertOk()->assertJsonPath('changed', 1)->assertJsonPath('order.supplier_reference', 'F-9001');

        $this->assertSame(600, $line->refresh()->unit_cost_cents);
        $layer = StockLayer::query()->where('article_id', $made['first'])->where('source', StockMovement::RECEIPT)->sole();
        $this->assertSame(600, $layer->unit_cost_cents);
        $issued = StockCostEntry::query()->where('article_id', $made['first'])->where('quantity', '<', 0)->sole();
        $this->assertSame(500, $issued->unit_cost_cents);
        $this->assertSame(600, Article::query()->findOrFail($made['first'])->cost_price_cents);
        $this->assertSame(PurchaseOrder::RECEIVED, PurchaseOrder::query()->findOrFail($made['order'])->status);
    }

    public function test_an_older_receipt_does_not_change_the_purchase_price_of_the_article(): void
    {
        $this->stockUser();
        $made = $this->received();
        $this->travel(1)->days();
        $this->postJson('/api/purchasing/orders/received', ['supplier_id' => $made['supplier']->id, 'lines' => [['article_id' => $made['first'], 'quantity' => '5', 'unit_cost_cents' => 550]]])->assertCreated();
        $line = PurchaseOrderLine::query()->where('order_id', $made['order'])->where('article_id', $made['first'])->sole();

        $this->postJson("/api/purchasing/orders/{$made['order']}/invoice/apply", ['lines' => [['line_id' => $line->id, 'unit_cost_cents' => 480]]])->assertOk();

        $this->assertSame(550, Article::query()->findOrFail($made['first'])->cost_price_cents);
        $this->assertSame([480, 550], StockLayer::query()->where('article_id', $made['first'])->orderBy('received_at')->pluck('unit_cost_cents')->all());
    }

    public function test_one_article_in_two_packs_matches_per_quantity_and_revises_only_its_own_layers(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 100]]);
        ArticleSupplier::query()->where('article_id', $article)->update(['supplier_sku' => 'A-SKU']);
        $order = $this->text($this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '40', 'unit_cost_cents' => 90, 'pack_name' => 'doos', 'pack_qty' => 40],
            ['article_id' => $article, 'quantity' => '20', 'unit_cost_cents' => 100, 'pack_name' => 'zak', 'pack_qty' => 10],
        ]])->assertCreated(), 'id');
        $box = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'doos')->sole();
        $bag = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'zak')->sole();
        $this->answer = [
            'kind' => 'factuur', 'supplier_name' => null, 'document_number' => 'F-1', 'document_date' => null, 'freight_amount' => null,
            'lines' => [
                ['supplier_sku' => 'A-SKU', 'ean' => null, 'description' => 'A per zak', 'quantity' => 20, 'unit' => 'st', 'unit_price' => 1.1, 'discount_pct' => null],
                ['supplier_sku' => 'A-SKU', 'ean' => null, 'description' => 'A per doos', 'quantity' => 40, 'unit' => 'st', 'unit_price' => 0.9, 'discount_pct' => null],
            ],
        ];

        /** @var array{rows: list<array{line_id: string}>, missing: list<mixed>, extra: list<mixed>} $comparison */
        $comparison = $this->readInvoice($order)->assertOk()->json('comparison');
        $this->assertSame([$bag->id, $box->id], array_column($comparison['rows'], 'line_id'));
        $this->assertSame(['sure', 'sure'], array_column($comparison['rows'], 'match'));
        $this->assertSame([[], []], [$comparison['missing'], $comparison['extra']]);

        $this->postJson("/api/purchasing/orders/{$order}/invoice/apply", ['lines' => [
            ['line_id' => $bag->id, 'unit_cost_cents' => 110],
            ['line_id' => $box->id, 'unit_cost_cents' => 90],
        ]])->assertOk()->assertJsonPath('changed', 1);
        $this->assertSame([90, 110], StockLayer::query()->where('article_id', $article)->where('source', StockMovement::RECEIPT)->orderBy('unit_cost_cents')->pluck('unit_cost_cents')->all());
    }

    public function test_two_packs_at_the_same_price_each_revise_their_own_layer(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 100]]);
        $order = $this->text($this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '40', 'unit_cost_cents' => 100, 'pack_name' => 'doos', 'pack_qty' => 40],
            ['article_id' => $article, 'quantity' => '20', 'unit_cost_cents' => 100, 'pack_name' => 'zak', 'pack_qty' => 10],
        ]])->assertCreated(), 'id');
        $box = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'doos')->sole();
        $bag = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'zak')->sole();

        $this->postJson("/api/purchasing/orders/{$order}/invoice/apply", ['lines' => [
            ['line_id' => $bag->id, 'unit_cost_cents' => 110],
            ['line_id' => $box->id, 'unit_cost_cents' => 95],
        ]])->assertOk()->assertJsonPath('changed', 2);
        $layers = StockLayer::query()->where('article_id', $article)->where('source', StockMovement::RECEIPT)->get();
        $this->assertSame(['20.0000' => 110, '40.0000' => 95], $layers->mapWithKeys(fn (StockLayer $layer): array => [$layer->quantity => $layer->unit_cost_cents])->sortKeys()->all());
    }

    public function test_a_line_received_in_two_parts_does_not_take_the_layer_of_another_line(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 100]]);
        $order = $this->text($this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '60', 'unit_cost_cents' => 100, 'pack_name' => 'doos', 'pack_qty' => 20],
            ['article_id' => $article, 'quantity' => '30', 'unit_cost_cents' => 110, 'pack_name' => 'zak', 'pack_qty' => 10],
        ]])->assertCreated(), 'id');
        $this->postJson("/api/purchasing/orders/{$order}/place")->assertOk();
        $box = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'doos')->sole();
        $bag = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'zak')->sole();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $box->id, 'quantity' => '40', 'seen' => '0']]])->assertOk();
        $this->travel(1)->seconds();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $bag->id, 'quantity' => '30', 'seen' => '0']]])->assertOk();
        $this->travel(1)->seconds();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $box->id, 'quantity' => '20', 'seen' => '40']]])->assertOk();

        // Different prices tell the lines apart, also when the box line (60) came in two parts.
        $this->postJson("/api/purchasing/orders/{$order}/invoice/apply", ['lines' => [
            ['line_id' => $box->id, 'unit_cost_cents' => 90],
            ['line_id' => $bag->id, 'unit_cost_cents' => 120],
        ]])->assertOk()->assertJsonPath('changed', 2);
        $layers = StockLayer::query()->where('article_id', $article)->where('source', StockMovement::RECEIPT)->orderBy('received_at')->get();
        $this->assertSame([['40.0000', 90], ['30.0000', 120], ['20.0000', 90]], $layers->map(fn (StockLayer $layer): array => [$layer->quantity, $layer->unit_cost_cents])->all());
    }

    public function test_a_layer_with_the_quantity_of_another_line_at_the_same_price_is_refused(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 100]]);
        $order = $this->text($this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '30', 'unit_cost_cents' => 100, 'pack_name' => 'doos', 'pack_qty' => 10],
            ['article_id' => $article, 'quantity' => '20', 'unit_cost_cents' => 100, 'pack_name' => 'zak', 'pack_qty' => 5],
        ]])->assertCreated(), 'id');
        $this->postJson("/api/purchasing/orders/{$order}/place")->assertOk();
        $box = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'doos')->sole();
        $bag = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'zak')->sole();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $box->id, 'quantity' => '10', 'seen' => '0']]])->assertOk();
        $this->travel(1)->seconds();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $box->id, 'quantity' => '20', 'seen' => '10']]])->assertOk();
        $this->travel(1)->seconds();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $bag->id, 'quantity' => '20', 'seen' => '0']]])->assertOk();

        $this->postJson("/api/purchasing/orders/{$order}/invoice/apply", ['lines' => [['line_id' => $bag->id, 'unit_cost_cents' => 90]]])
            ->assertStatus(409)->assertJsonPath('code', 'layers_unclear');
        $this->assertSame([100], StockLayer::query()->where('article_id', $article)->where('source', StockMovement::RECEIPT)->distinct()->pluck('unit_cost_cents')->all());
    }

    public function test_two_lines_both_received_in_parts_at_the_same_price_are_refused_instead_of_guessed(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 100]]);
        $order = $this->text($this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '60', 'unit_cost_cents' => 100, 'pack_name' => 'doos', 'pack_qty' => 20],
            ['article_id' => $article, 'quantity' => '30', 'unit_cost_cents' => 100, 'pack_name' => 'zak', 'pack_qty' => 10],
        ]])->assertCreated(), 'id');
        $this->postJson("/api/purchasing/orders/{$order}/place")->assertOk();
        $box = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'doos')->sole();
        $bag = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'zak')->sole();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $box->id, 'quantity' => '40', 'seen' => '0'], ['line_id' => $bag->id, 'quantity' => '10', 'seen' => '0']]])->assertOk();
        $this->travel(1)->seconds();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $box->id, 'quantity' => '20', 'seen' => '40'], ['line_id' => $bag->id, 'quantity' => '20', 'seen' => '10']]])->assertOk();

        $this->postJson("/api/purchasing/orders/{$order}/invoice/apply", ['lines' => [
            ['line_id' => $box->id, 'unit_cost_cents' => 90],
            ['line_id' => $bag->id, 'unit_cost_cents' => 120],
        ]])->assertStatus(409)->assertJsonPath('code', 'layers_unclear');
        $this->assertSame([100, 100], [$box->refresh()->unit_cost_cents, $bag->refresh()->unit_cost_cents]);
        $this->assertSame([100], StockLayer::query()->where('article_id', $article)->where('source', StockMovement::RECEIPT)->distinct()->pluck('unit_cost_cents')->all());
    }

    public function test_an_unclear_choice_between_two_packs_is_never_a_sure_match(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 100]]);
        ArticleSupplier::query()->where('article_id', $article)->update(['supplier_sku' => 'A-SKU']);
        $order = $this->text($this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '40', 'unit_cost_cents' => 90, 'pack_name' => 'doos', 'pack_qty' => 40],
            ['article_id' => $article, 'quantity' => '20', 'unit_cost_cents' => 100, 'pack_name' => 'zak', 'pack_qty' => 10],
        ]])->assertCreated(), 'id');
        $this->answer = [
            'kind' => 'factuur', 'supplier_name' => null, 'document_number' => 'F-3', 'document_date' => null, 'freight_amount' => null,
            'lines' => [['supplier_sku' => 'A-SKU', 'ean' => null, 'description' => 'A', 'quantity' => 30, 'unit' => 'st', 'unit_price' => 1.0, 'discount_pct' => null]],
        ];

        $this->readInvoice($order)->assertOk()->assertJsonPath('comparison.rows.0.match', 'suggestion');
    }

    public function test_a_line_not_received_yet_is_not_missing_from_the_invoice(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $first = $this->article('A-1');
        $second = $this->article('B-2');
        $this->link($first, [[$supplier, 500]]);
        ArticleSupplier::query()->where('article_id', $first)->update(['supplier_sku' => 'A-SKU']);
        $order = $this->text($this->postJson('/api/purchasing/orders', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $first, 'quantity' => '10', 'unit_cost_cents' => 500],
            ['article_id' => $second, 'quantity' => '2', 'unit_cost_cents' => 300],
        ]])->assertCreated(), 'id');
        $this->postJson("/api/purchasing/orders/{$order}/place")->assertOk();
        $line = PurchaseOrderLine::query()->where('order_id', $order)->where('article_id', $first)->sole();
        $this->postJson("/api/purchasing/orders/{$order}/receive", ['lines' => [['line_id' => $line->id, 'quantity' => '10', 'seen' => '0']]])->assertOk();
        $this->answer = [
            'kind' => 'factuur', 'supplier_name' => null, 'document_number' => 'F-2', 'document_date' => null, 'freight_amount' => null,
            'lines' => [['supplier_sku' => 'A-SKU', 'ean' => null, 'description' => 'A', 'quantity' => 10, 'unit' => 'st', 'unit_price' => 5.0, 'discount_pct' => null]],
        ];

        $this->readInvoice($order)->assertOk()->assertJsonPath('comparison.missing', [])->assertJsonCount(1, 'comparison.rows');
    }

    public function test_an_invoice_counted_in_packs_is_converted_to_pieces(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $this->link($article, [[$supplier, 100]]);
        ArticleSupplier::query()->where('article_id', $article)->update(['supplier_sku' => 'A-SKU']);
        $order = $this->text($this->postJson('/api/purchasing/orders/received', ['supplier_id' => $supplier->id, 'lines' => [
            ['article_id' => $article, 'quantity' => '40', 'unit_cost_cents' => 90, 'pack_name' => 'doos', 'pack_qty' => 40],
            ['article_id' => $article, 'quantity' => '20', 'unit_cost_cents' => 100, 'pack_name' => 'zak', 'pack_qty' => 10],
        ]])->assertCreated(), 'id');
        $box = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'doos')->sole();
        $bag = PurchaseOrderLine::query()->where('order_id', $order)->where('pack_name', 'zak')->sole();
        $this->answer = [
            'kind' => 'factuur', 'supplier_name' => null, 'document_number' => 'F-4', 'document_date' => null, 'freight_amount' => null,
            'lines' => [
                // The unit is the pack name: 1 box of 40 for € 38,00 = 40 pieces of € 0,95.
                ['supplier_sku' => 'A-SKU', 'ean' => null, 'description' => 'A doos', 'quantity' => 1, 'unit' => 'Doos', 'unit_price' => 38.0, 'discount_pct' => null],
                // No pack unit, but 2 × 10 is what was booked: 2 bags for € 11,00 = 20 pieces of € 1,10.
                ['supplier_sku' => 'A-SKU', 'ean' => null, 'description' => 'A zak', 'quantity' => 2, 'unit' => 'st', 'unit_price' => 11.0, 'discount_pct' => null],
            ],
        ];

        $this->readInvoice($order)->assertOk()
            ->assertJsonPath('comparison.rows.0.line_id', $box->id)
            ->assertJsonPath('comparison.rows.0.document_quantity', '40')
            ->assertJsonPath('comparison.rows.0.quantity_diff', '0')
            ->assertJsonPath('comparison.rows.0.document_cost_cents', 95)
            ->assertJsonPath('comparison.rows.0.cost_diff_cents', 5)
            ->assertJsonPath('comparison.rows.0.document_pack', ['name' => 'doos', 'qty' => 40, 'quantity' => '1', 'unit_cost_cents' => 3800])
            ->assertJsonPath('comparison.rows.1.line_id', $bag->id)
            ->assertJsonPath('comparison.rows.1.match', 'sure')
            ->assertJsonPath('comparison.rows.1.document_quantity', '20')
            ->assertJsonPath('comparison.rows.1.document_cost_cents', 110)
            ->assertJsonPath('comparison.rows.1.document_pack.qty', 10);

        $this->postJson("/api/purchasing/orders/{$order}/invoice/apply", ['lines' => [
            ['line_id' => $box->id, 'unit_cost_cents' => 95],
            ['line_id' => $bag->id, 'unit_cost_cents' => 110],
        ]])->assertOk()->assertJsonPath('changed', 2);
        $this->assertSame([95, 110], StockLayer::query()->where('article_id', $article)->where('source', StockMovement::RECEIPT)->orderBy('unit_cost_cents')->pluck('unit_cost_cents')->all());
    }

    public function test_an_invoice_in_pieces_and_a_plain_line_are_not_converted(): void
    {
        $this->stockUser();
        ['order' => $order] = $this->received();
        $this->answer = [
            'kind' => 'factuur', 'supplier_name' => null, 'document_number' => 'F-5', 'document_date' => null, 'freight_amount' => null,
            'lines' => [['supplier_sku' => 'A-SKU', 'ean' => null, 'description' => 'A', 'quantity' => 10, 'unit' => 'st', 'unit_price' => 5.0, 'discount_pct' => null]],
        ];

        $this->readInvoice($order)->assertOk()
            ->assertJsonPath('comparison.rows.0.document_quantity', '10')
            ->assertJsonPath('comparison.rows.0.document_cost_cents', 500)
            ->assertJsonPath('comparison.rows.0.document_pack', null);
    }
}
