<?php

namespace Tests\Feature\Domains\Stock;

use App\Domains\Articles\Article;
use App\Domains\Audit\AuditEntry;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Stock\Files\StockFile;
use App\Domains\Stock\Files\StockFiles;
use App\Domains\Stock\Quantity;
use App\Domains\Stock\StockLayer;
use App\Domains\Stock\StockLedger;
use App\Domains\Stock\StockMovement;
use App\Models\User;
use App\Support\Spreadsheet\XlsxWriter;
use App\Support\Spreadsheet\ZipWriter;
use App\Support\Tenancy\Tenant;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/** Files with a receipt, purchase order or freight invoice (Melding: TAK-0677), and what may not be uploaded. */
final class StockFilesTest extends TestCase
{
    use RefreshDatabase, StockTestHelpers;

    private const string PDF = "%PDF-1.4\nfactuur\n%%EOF";

    private function admin(): User
    {
        $user = User::factory()->admin()->create();
        $this->actingAs($user);

        return $user;
    }

    /** @return TestResponse<Response> */
    private function upload(string $address, string $bytes = self::PDF, string $name = 'factuur.pdf', string $block = 'inkoop', string $kind = 'factuur'): TestResponse
    {
        return $this->post("/api/stock/files/{$address}", ['file' => UploadedFile::fake()->createWithContent($name, $bytes), 'block' => $block, 'kind' => $kind], ['Accept' => 'application/json']);
    }

    /** Books a receipt through "Voorraad boeken" and gives its batch key. */
    private function book(Article ...$articles): string
    {
        $batch = (string) Str::uuid7();
        $rows = array_map(static fn (Article $article): array => ['code' => $article->code, 'quantity' => '5', 'cost_price' => '1,00'], $articles);
        $this->postJson('/api/stock/bulk-book', ['kind' => 'ontvangst', 'note' => '', 'rows' => $rows, 'batch' => $batch, 'apply' => true])->assertOk()->assertJsonPath('updated', count($articles));

        return $batch;
    }

    private function movementOf(Article $article): string
    {
        return StockMovement::query()->where('article_id', $article->id)->latest('created_at')->firstOrFail()->id;
    }

    private function bookFreight(Article $article, string $number = 'V-1'): string
    {
        $layer = StockLayer::query()->where('article_id', $article->id)->firstOrFail()->id;
        $id = $this->postJson('/api/stock/freight/invoices', ['amount_cents' => 1000, 'carrier' => 'Vervoer', 'invoice_number' => $number, 'invoice_date' => '2027-01-02', 'note' => '', 'layer_ids' => [$layer]])->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    /** @param  array<string, string>  $entries */
    private function zip(array $entries): string
    {
        $zip = new ZipWriter;
        foreach ($entries as $name => $content) {
            $zip->add($name, $content);
        }

        return $zip->build();
    }

    private function workbook(string $types = ''): string
    {
        $types = $types !== '' ? $types : '<Types><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/></Types>';

        return $this->zip(['[Content_Types].xml' => $types, 'xl/workbook.xml' => '<workbook/>']);
    }

    public function test_only_whoever_sees_purchase_prices_gets_to_the_files(): void
    {
        $id = (string) Str::uuid7();
        $routes = [['GET', "/api/stock/files/{$id}"], ['DELETE', "/api/stock/files/{$id}"], ['GET', "/api/stock/files/movements/{$id}"], ['POST', "/api/stock/files/movements/{$id}"]];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        // Everything of stock, but no purchase prices.
        $this->actingAs(User::factory()->withRights('voorraad.inzien', 'voorraad.bewerken', 'voorraad.volledig', 'voorraad.correctie')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
        $this->receive($this->article(), '1');
        $this->assertArrayNotHasKey('files', (array) $this->getJson('/api/stock/movements')->assertOk()->json('data.0'));

        $this->admin();
        $this->getJson("/api/stock/files/{$id}")->assertNotFound();
        $this->deleteJson("/api/stock/files/{$id}")->assertNotFound();
        foreach (StockFiles::OWNERS as $owner) {
            $this->getJson("/api/stock/files/{$owner}/{$id}")->assertNotFound();
            $this->upload("{$owner}/{$id}")->assertNotFound();
        }
        $this->getJson("/api/stock/files/orders/{$id}x")->assertNotFound();
        $this->getJson("/api/stock/files/plans/{$id}")->assertNotFound();
    }

    public function test_a_booking_of_voorraad_boeken_keeps_purchase_and_freight_files_for_all_its_receipts(): void
    {
        $admin = $this->admin();
        [$first, $second] = [$this->article('A-1'), $this->article('A-2')];
        $batch = $this->book($first, $second);

        $this->upload("bookings/{$batch}", name: '../Factuur "één" 12.PDF')->assertCreated()
            ->assertJsonPath('data.0.name', 'Factuur één 12.pdf')->assertJsonPath('data.0.block', 'inkoop')->assertJsonPath('data.0.kind', 'factuur')
            ->assertJsonPath('data.0.by', $admin->name)->assertJsonPath('data.0.freight_invoice', null);
        $this->upload("bookings/{$batch}", "%PDF-1.4\npakbon\n%%EOF", 'pakbon.pdf', kind: 'pakbon')->assertCreated();
        $this->upload("bookings/{$batch}", "%PDF-1.4\ncmr\n%%EOF", 'cmr.pdf', 'vracht', 'vrachtbrief')->assertCreated()->assertJsonCount(3, 'data');

        // Every movement of the booking shows the same files, and a later file can be added from there.
        $this->getJson('/api/stock/files/movements/'.$this->movementOf($second))->assertOk()->assertJsonCount(3, 'data');
        $file = $this->upload('movements/'.$this->movementOf($first), "%PDF-1.4\nlater\n%%EOF", 'later.pdf', kind: 'overig')->assertCreated()->assertJsonCount(4, 'data')->json('data.0.id');
        $this->getJson('/api/stock/movements')->assertOk()->assertJsonPath('data.0.files', 4)->assertJsonPath('data.1.files', 4);

        $this->assertIsString($file);
        $stored = DB::table('stock_files')->where('id', $file)->value('data');
        $this->assertIsString($stored);
        $this->assertStringNotContainsString('factuur', $stored);
        $answer = $this->get("/api/stock/files/{$file}")->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; sandbox");
        $this->assertSame(self::PDF, $answer->getContent());
        $this->assertStringStartsWith('attachment; filename="Factuur een 12.pdf"', (string) $answer->headers->get('Content-Disposition'));

        $this->deleteJson("/api/stock/files/{$file}")->assertNoContent();
        $this->getJson("/api/stock/files/bookings/{$batch}")->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame(1, AuditEntry::query()->where('event', 'stock.file_deleted')->count());
        $this->assertSame(4, AuditEntry::query()->where('event', 'stock.file_stored')->count());
    }

    public function test_receipts_from_before_this_update_can_get_files(): void
    {
        $user = $this->admin();
        [$first, $second] = [$this->article('A-1'), $this->article('A-2')];
        $ledger = app(StockLedger::class);
        $ledger->book($first->id, Quantity::SCALE, StockMovement::RECEIPT, 'bulk-boeken', '', $user);
        $ledger->book($second->id, Quantity::SCALE, StockMovement::RECEIPT, 'bulk-boeken', '', $user);

        $this->upload('movements/'.$this->movementOf($first))->assertCreated();
        $this->getJson('/api/stock/files/movements/'.$this->movementOf($first))->assertOk()->assertJsonCount(1, 'data');
        // Without a batch key nothing tells that these belong together.
        $this->getJson('/api/stock/files/movements/'.$this->movementOf($second))->assertOk()->assertJsonCount(0, 'data');

        // A movement that is no receipt has no files.
        $ledger->book($first->id, -Quantity::SCALE, StockMovement::CORRECTION, 'handmatig', '', $user);
        $correction = StockMovement::query()->where('kind', StockMovement::CORRECTION)->firstOrFail()->id;
        $this->upload("movements/{$correction}")->assertNotFound();
        $rows = (array) $this->getJson('/api/stock/movements')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([null, 0, 1], array_map(static fn (mixed $row): mixed => is_array($row) ? ($row['files'] ?? null) : false, $rows));
    }

    public function test_the_files_of_a_freight_invoice_stay_apart_and_show_at_its_receipts(): void
    {
        $this->admin();
        [$first, $second, $loose] = [$this->article('A-1'), $this->article('A-2'), $this->article('A-3')];
        $batch = $this->book($first, $second);
        $this->receive($loose, '3', 100);
        $invoice = $this->bookFreight($first, 'V-77');
        $other = $this->bookFreight($loose, 'V-78');
        $this->upload("bookings/{$batch}")->assertCreated();
        $this->upload("freight-invoices/{$invoice}", block: 'vracht', kind: 'vrachtfactuur')->assertCreated()->assertJsonCount(1, 'data');
        $this->upload("freight-invoices/{$other}", block: 'vracht', kind: 'vrachtfactuur')->assertCreated();

        $this->getJson("/api/stock/files/freight-invoices/{$invoice}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.block', 'vracht');
        $this->getJson("/api/stock/files/bookings/{$batch}")->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.1.freight_invoice', 'V-77')->assertJsonPath('data.1.block', 'vracht');
        $this->getJson('/api/stock/files/movements/'.$this->movementOf($loose))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.freight_invoice', 'V-78');
        $this->getJson('/api/stock/movements?article='.$loose->id)->assertOk()->assertJsonPath('data.0.files', 1);
        $this->getJson('/api/stock/movements?article='.$second->id)->assertOk()->assertJsonPath('data.0.files', 2);
        $this->getJson('/api/stock/freight/invoices')->assertOk()->assertJsonPath('data.0.files', 1);
    }

    public function test_a_receipt_of_a_purchase_order_has_the_files_of_that_order(): void
    {
        $user = $this->admin();
        $article = $this->article();
        $order = $this->order($article);
        app(StockLedger::class)->book($article->id, Quantity::SCALE, StockMovement::RECEIPT, 'inkoop:'.$order->number, '', $user);

        $this->upload("orders/{$order->id}")->assertCreated();
        $this->upload("orders/{$order->id}", "%PDF-1.4\npakbon\n%%EOF", 'pakbon.pdf', kind: 'pakbon')->assertCreated();
        $this->upload('movements/'.$this->movementOf($article), block: 'vracht', kind: 'vrachtfactuur')->assertCreated()->assertJsonCount(3, 'data');
        $this->getJson("/api/stock/files/orders/{$order->id}")->assertOk()->assertJsonCount(3, 'data');
        $this->getJson('/api/stock/movements')->assertOk()->assertJsonPath('data.0.files', 3);
    }

    public function test_the_single_document_of_an_order_is_taken_over(): void
    {
        $this->admin();
        $order = $this->order($this->article());
        DB::table('purchase_order_documents')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $order->tenant_id, 'order_id' => $order->id, 'name' => 'Document IO.pdf', 'size' => strlen(self::PDF),
            'content_hash' => hash('sha256', self::PDF), 'data' => Crypt::encryptString(self::PDF), 'created_at' => now(), 'updated_at' => now()]);
        $migration = require database_path('migrations/0710_create_stock_files_table.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $this->assertTrue(method_exists($migration, 'up') && method_exists($migration, 'down'));
        $migration->down();
        $migration->up();

        $file = $this->getJson("/api/stock/files/orders/{$order->id}")->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.block', 'inkoop')->assertJsonPath('data.0.name', 'Document IO.pdf')->json('data.0.id');
        $this->assertIsString($file);
        $this->assertSame(self::PDF, $this->get("/api/stock/files/{$file}")->assertOk()->getContent());
    }

    public function test_photos_lose_their_place_and_a_workbook_is_kept(): void
    {
        $this->admin();
        $article = $this->article();
        $this->receive($article, '1');
        $address = 'movements/'.$this->movementOf($article);

        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
        $secret = 'GPSLatitude 52.3';
        $chunk = pack('N', strlen($secret)).'tEXt'.$secret.pack('N', crc32('tEXt'.$secret));
        $this->upload($address, substr($png, 0, 33).$chunk.substr($png, 33), 'foto.pdf', kind: 'pakbon')->assertCreated()->assertJsonPath('data.0.name', 'foto.png');
        $this->assertSame($png, Crypt::decryptString(StockFile::query()->sole()->data));

        $sheet = (new XlsxWriter)->build([['name' => 'Blad', 'header' => ['A'], 'rows' => [['1']]]]);
        $this->upload($address, $sheet, 'lijst.xlsx')->assertCreated()->assertJsonPath('data.1.name', 'lijst.xlsx');
        $this->upload($address, $this->workbook(), 'kaal.xlsx')->assertCreated();
    }

    public function test_what_is_not_an_invoice_photo_or_workbook_is_refused_whatever_its_name(): void
    {
        $this->admin();
        $article = $this->article();
        $this->receive($article, '1');
        $address = 'movements/'.$this->movementOf($article);
        $sheet = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';

        $refused = [
            'a web page' => ['<html><script>alert(1)</script></html>', 'factuur.pdf'],
            'a drawing with script' => ['<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>', 'foto.png'],
            'a program' => ["MZ\x90\x00", 'factuur.pdf'],
            'a PDF with script' => ["%PDF-1.4\n<< /JavaScript (x) >>\n%%EOF", 'factuur.pdf'],
            'a broken PDF' => ["%PDF-1.4\n", 'factuur.pdf'],
            'nothing' => ['', 'factuur.pdf'],
            'another archive' => [$this->zip(['a.exe' => 'x']), 'lijst.xlsx'],
            'a workbook with macros' => [$this->workbook('<Types><Override ContentType="application/vnd.ms-excel.sheet.macroEnabled.main+xml"/></Types>'), 'lijst.xlsx'],
            'hidden macros' => [$this->workbook('<Types><Override ContentType="'.$sheet.'"/><Override ContentType="application/vnd.ms-office.&#118;baProject"/></Types>'), 'lijst.xlsx'],
            'a broken archive' => ["PK\x03\x04kapot", 'lijst.xlsx'],
            'an old workbook' => ["\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1", 'lijst.xls'],
        ];
        foreach ($refused as $what => [$bytes, $name]) {
            $this->assertSame(422, $this->upload($address, $bytes, $name)->assertJsonValidationErrors('file')->status(), $what);
        }
        $this->upload($address, block: 'verkoop')->assertUnprocessable()->assertJsonValidationErrors('block');
        $this->upload($address, block: 'vracht', kind: 'pakbon')->assertUnprocessable()->assertJsonValidationErrors('kind');
        $this->postJson("/api/stock/files/{$address}", ['block' => ['inkoop'], 'kind' => 'factuur', 'file' => 'tekst'])->assertUnprocessable()->assertJsonValidationErrors(['block', 'file']);
        $this->post("/api/stock/files/{$address}", ['file' => UploadedFile::fake()->create('groot.pdf', 10241), 'block' => 'inkoop', 'kind' => 'factuur'], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['file' => 'hoogstens 10 MB']);
        $this->assertSame(0, StockFile::query()->count());
    }

    public function test_the_same_file_twice_is_kept_once_and_there_is_a_maximum(): void
    {
        $this->admin();
        $article = $this->article();
        $this->receive($article, '1');
        $address = 'movements/'.$this->movementOf($article);

        $this->upload($address)->assertCreated()->assertJsonCount(1, 'data');
        $this->upload($address, name: 'andere naam.pdf')->assertOk()->assertJsonCount(1, 'data');
        // One PDF with goods and freight on it may be in both blocks.
        $this->upload($address, block: 'vracht', kind: 'vrachtfactuur')->assertCreated()->assertJsonCount(2, 'data');
        for ($number = 3; $number <= StockFiles::MAX_PER_OWNER; $number++) {
            $this->upload($address, "%PDF-1.4\n{$number}\n%%EOF")->assertCreated();
        }
        $this->upload($address, "%PDF-1.4\nte veel\n%%EOF")->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertSame(StockFiles::MAX_PER_OWNER, StockFile::query()->count());
    }

    public function test_uploads_have_their_own_limit(): void
    {
        $this->admin();
        $article = $this->article();
        $this->receive($article, '1');
        $address = 'movements/'.$this->movementOf($article);
        for ($number = 1; $number <= 60; $number++) {
            $this->upload($address)->assertSuccessful();
        }
        $this->upload($address)->assertTooManyRequests();
        $this->getJson("/api/stock/files/{$address}")->assertOk();
    }

    public function test_files_of_another_organisation_do_not_exist_here(): void
    {
        $this->admin();
        $article = $this->article();
        $this->receive($article, '1');
        $movement = $this->movementOf($article);
        $file = $this->upload("movements/{$movement}")->assertCreated()->json('data.0.id');
        $this->assertIsString($file);
        $other = Tenant::query()->create(['name' => 'Ander bedrijf']);

        DB::table('stock_files')->where('id', $file)->update(['tenant_id' => $other->id]);
        $this->getJson("/api/stock/files/{$file}")->assertNotFound();
        $this->deleteJson("/api/stock/files/{$file}")->assertNotFound();
        $this->getJson("/api/stock/files/movements/{$movement}")->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/stock/movements')->assertOk()->assertJsonPath('data.0.files', 0);

        DB::table('stock_movements')->where('id', $movement)->update(['tenant_id' => $other->id]);
        $this->getJson("/api/stock/files/movements/{$movement}")->assertNotFound();
        $this->upload("movements/{$movement}")->assertNotFound();
    }

    private function order(Article $article): PurchaseOrder
    {
        $supplier = (string) Str::uuid7();
        DB::table('suppliers')->insert(['id' => $supplier, 'tenant_id' => $article->tenant_id, 'name' => 'Leverancier', 'order_email' => '', 'country' => 'NL', 'currency' => 'EUR', 'created_at' => now(), 'updated_at' => now()]);

        return PurchaseOrder::query()->create(['number' => 'IO2027-0007', 'supplier_id' => $supplier, 'status' => 'besteld', 'origin' => PurchaseOrder::MANUAL]);
    }
}
