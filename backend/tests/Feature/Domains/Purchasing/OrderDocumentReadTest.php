<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\ArticleSupplier;
use App\Domains\Purchasing\Documents\OrderDocumentFailed;
use App\Domains\Purchasing\Documents\OrderDocumentReader;
use App\Domains\Settings\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Reading a supplier document (TAK-0021): the AI only proposes; articles are linked on an unambiguous code, a lookalike
 * description is a suggestion, and nothing is booked.
 */
final class OrderDocumentReadTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /** @var array<mixed> */
    public array $answer = [];

    public ?OrderDocumentFailed $failure = null;

    protected function setUp(): void
    {
        parent::setUp();
        $test = $this;
        $this->app->instance(OrderDocumentReader::class, new class($test) implements OrderDocumentReader
        {
            public function __construct(private readonly OrderDocumentReadTest $test) {}

            public function read(string $apiKey, string $model, string $pdfBase64): array
            {
                if ($this->test->failure !== null) {
                    throw $this->test->failure;
                }

                return ['answer' => $this->test->answer, 'model' => $model];
            }
        });
        $settings = app(Settings::class);
        $settings->set('anthropicApiKey', 'sk-ant-test-0000000000000000');
        $settings->set('aiEnabled', true);
    }

    /** @return TestResponse<Response> */
    private function upload(string $content = "%PDF-1.4\n"): TestResponse
    {
        return $this->post('/api/purchasing/documents/read', ['file' => UploadedFile::fake()->createWithContent('bevestiging.pdf', $content)], ['Accept' => 'application/json']);
    }

    public function test_rights_and_file_are_checked(): void
    {
        $this->upload()->assertUnauthorized();
        $this->actingAs(User::factory()->create());
        $this->upload()->assertForbidden();
        $this->stockUser();
        $this->upload('geen pdf')->assertUnprocessable()->assertJsonPath('code', 'invalid_file');
        $this->postJson('/api/purchasing/documents/read', [])->assertUnprocessable()->assertJsonValidationErrors('file');
    }

    public function test_lines_are_linked_on_code_and_a_description_is_only_a_suggestion(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $first = $this->article('FJ1A');
        $second = $this->article('POMP-2', ['name' => 'Pedrollo pomp']);
        $this->link($first, [[$supplier, 11000]]);
        ArticleSupplier::query()->where('article_id', $first)->update(['supplier_sku' => 'FJ1A-400']);
        $this->answer = [
            'kind' => 'orderbevestiging', 'supplier_name' => $supplier->name, 'document_number' => '2026-4411', 'document_date' => '2026-12-01', 'freight_amount' => 85.0,
            'lines' => [
                ['supplier_sku' => 'FJ1A-400', 'ean' => null, 'description' => 'Futurejet', 'quantity' => 4, 'unit' => 'st', 'unit_price' => 218.0, 'discount_pct' => 45],
                ['supplier_sku' => null, 'ean' => null, 'description' => 'pedrollo POMP', 'quantity' => 10, 'unit' => 'st', 'unit_price' => 15.0, 'discount_pct' => null],
                ['supplier_sku' => 'ONBEKEND', 'ean' => null, 'description' => 'Iets anders', 'quantity' => 1, 'unit' => null, 'unit_price' => null, 'discount_pct' => null],
            ],
        ];

        /** @var array{supplier_id: string|null, freight_cents: int|null, lines: list<array<string, mixed>>} $proposal */
        $proposal = $this->upload()->assertOk()->json('proposal');

        $this->assertSame($supplier->id, $proposal['supplier_id']);
        $this->assertSame(8500, $proposal['freight_cents']);
        $this->assertSame('sure', $proposal['lines'][0]['match']);
        $this->assertSame($first, $proposal['lines'][0]['article_id']);
        $this->assertSame(11990, $proposal['lines'][0]['unit_cost_cents']);
        $this->assertSame('suggestion', $proposal['lines'][1]['match']);
        $this->assertSame($second, $proposal['lines'][1]['article_id']);
        $this->assertSame('none', $proposal['lines'][2]['match']);
        $this->assertNull($proposal['lines'][2]['article_id']);
    }

    public function test_a_supplier_number_of_another_supplier_is_never_a_sure_match(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('FJ1A');
        $this->link($article, [[$supplier, 11000]]);
        ArticleSupplier::query()->where('article_id', $article)->update(['supplier_sku' => '1234']);
        $this->answer = ['kind' => 'factuur', 'supplier_name' => 'Onbekende BV', 'document_number' => '1', 'document_date' => null, 'freight_amount' => null,
            'lines' => [['supplier_sku' => '1234', 'ean' => null, 'description' => 'Iets', 'quantity' => 1, 'unit' => null, 'unit_price' => 10.0, 'discount_pct' => null]]];

        /** @var array{supplier_id: string|null, freight_cents: int|null, lines: list<array<string, mixed>>} $proposal */
        $proposal = $this->upload()->assertOk()->json('proposal');

        $this->assertNull($proposal['supplier_id']);
        $this->assertSame('none', $proposal['lines'][0]['match']);
    }

    public function test_ai_off_or_failing_gives_a_readable_error(): void
    {
        $this->stockUser();
        $this->failure = new OrderDocumentFailed('auth', 'Sleutel geweigerd.');
        $this->upload()->assertStatus(502)->assertJsonPath('code', 'auth');
        $this->failure = null;
        app(Settings::class)->set('aiEnabled', false);
        $this->upload()->assertStatus(409)->assertJsonPath('code', 'disabled');
    }

    public function test_a_carrier_invoice_is_read_into_the_freight_form_without_booking(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $order = $this->text($this->order($this->supplier(), [['article_id' => $this->article('A-1'), 'quantity' => '2']]), 'id');
        $url = "/api/purchasing/orders/{$order}/freight-invoice/read";
        $this->answer = ['kind' => 'factuur', 'supplier_name' => 'Transport BV', 'document_number' => 'V-77', 'document_date' => '2026-12-01', 'freight_amount' => 45.5, 'lines' => []];
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('v.pdf', "%PDF-1.4\n")], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('amount_cents', 4550)->assertJsonPath('carrier', 'Transport BV')->assertJsonPath('invoice_number', 'V-77')->assertJsonPath('invoice_date', '2026-12-01');
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('v.txt', 'geen pdf')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->post($url, ['file' => UploadedFile::fake()->createWithContent('v.pdf', "%PDF-1.4\n")], ['Accept' => 'application/json'])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->post('/api/purchasing/orders/'.Str::uuid7().'/freight-invoice/read', ['file' => UploadedFile::fake()->createWithContent('v.pdf', "%PDF-1.4\n")], ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_a_line_gives_the_packs_of_the_supplier_in_pieces_and_a_free_article_costs_nothing(): void
    {
        $this->stockUser();
        $supplier = $this->supplier('Bosta');
        $article = $this->article('KOP-1');
        $free = $this->article('GRATIS');
        $this->putJson("/api/articles/{$article}/suppliers", ['suppliers' => [[
            'supplier_id' => $supplier->id, 'cost_price_cents' => 120, 'order_qty' => 1, 'preferred' => true,
            'packs' => [['name' => 'Zak', 'qty' => 10, 'supplier_sku' => 'Z-10', 'cost_price_cents' => 1100]],
        ]]])->assertOk();
        $this->answer = ['kind' => 'factuur', 'supplier_name' => 'Onleesbaar', 'document_number' => '1', 'document_date' => null, 'freight_amount' => null, 'lines' => [
            ['supplier_sku' => 'KOP-1', 'ean' => null, 'description' => 'Koppeling', 'quantity' => 2, 'unit' => 'zak', 'unit_price' => 11.0, 'discount_pct' => null],
            ['supplier_sku' => 'GRATIS', 'ean' => null, 'description' => 'Actie', 'quantity' => 1, 'unit' => 'st', 'unit_price' => 10.0, 'discount_pct' => 100],
        ]];

        $file = UploadedFile::fake()->createWithContent('factuur.pdf', "%PDF-1.4\n");
        $this->post('/api/purchasing/documents/read', ['file' => $file, 'supplier_id' => $supplier->id], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('proposal.lines.0.quantity', '2')->assertJsonPath('proposal.lines.0.unit', 'zak')
            ->assertJsonPath('proposal.lines.0.packs.0', ['name' => 'Zak', 'qty' => 10, 'supplier_sku' => 'Z-10', 'cost_price_cents' => 1100, 'quantity' => '20', 'unit_cost_cents' => 110])
            ->assertJsonPath('proposal.lines.1.article_id', $free)->assertJsonPath('proposal.lines.1.unit_cost_cents', 0)->assertJsonPath('proposal.lines.1.packs', []);
    }
}
