<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Articles\Article;
use App\Domains\Purchasing\ProposalDismissal;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderDocument;
use App\Domains\Purchasing\PurchaseOrderLine;
use App\Domains\Purchasing\SupplierDiscountRule;
use App\Domains\Purchasing\SupplierPrice;
use App\Domains\Purchasing\SupplierPriceChange;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use App\Domains\WorkOrders\LegacyWorkOrderImport;
use App\Support\Legacy\LegacyLinks;
use App\Support\Legacy\LegacySchema;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\Feature\Domains\Stock\StockTestHelpers;
use Tests\Support\OrderRows;
use Tests\TestCase;

/** inkoop:import-oud reads a fake old schema in the transaction of the test, so nothing is left behind. */
final class LegacyPurchasingImportTest extends TestCase
{
    use OrderRows;
    use RefreshDatabase;
    use StockTestHelpers;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string SUPPLIER = '0193a1c2-7d4e-7f00-8a00-00000000e001';

    private const string ORDER = '0193a1c2-7d4e-7f00-8a00-00000000d001';

    private string $articleId = '';

    private string $otherArticleId = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::unprepared(<<<'SQL'
            CREATE SCHEMA oude_app_test;
            CREATE TABLE oude_app_test.tenants (id uuid PRIMARY KEY, slug text, environment text, parent_id uuid, created_at timestamptz);
            CREATE TABLE oude_app_test.purchase_orders (id uuid, tenant_id uuid, number text, supplier_id uuid, status text, origin text, expected_date text, supplier_reference text,
                notes text, created_by text, created_at timestamptz, updated_at timestamptz, ordered_at timestamptz, closed_at timestamptz);
            CREATE TABLE oude_app_test.purchase_order_lines (id uuid, tenant_id uuid, order_id uuid, item_id uuid, position bigint, code text, name text, unit text,
                supplier_sku text, qty numeric, unit_cost numeric, received_qty numeric);
            CREATE TABLE oude_app_test.purchase_proposal_dismissals (tenant_id uuid, item_id uuid, dismissed_at timestamptz);
            CREATE TABLE oude_app_test.supplier_price_lists (id uuid, tenant_id uuid, supplier_id uuid, file_name text, changed bigint, added bigint, skipped bigint, created_at timestamptz);
            CREATE TABLE oude_app_test.supplier_price_changes (id uuid, tenant_id uuid, supplier_id uuid, item_id uuid, list_id uuid, effective_on text, supplier_sku text,
                gross_price numeric, discount_pct numeric, cost_price numeric, created_at timestamptz);
            CREATE TABLE oude_app_test.supplier_discount_rules (id uuid, tenant_id uuid, supplier_id uuid, category_id uuid, item_id uuid, discount_pct numeric, created_at timestamptz);
            CREATE TABLE oude_app_test.item_suppliers (id uuid, tenant_id uuid, item_id uuid, supplier_id uuid, cost_price numeric, gross_price numeric, discount_pct numeric, price_list_at timestamptz);
            SQL);
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);
        Supplier::query()->forceCreate(['id' => self::SUPPLIER, 'name' => 'Bosta']);
        $this->articleId = $this->article('KBI.20.12')->id;
        $this->otherArticleId = $this->article('KBI.25.12')->id;
    }

    public function test_dry_run_counts_without_writing(): void
    {
        $this->seedOldOrder();

        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Proefrun');

        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    public function test_imports_orders_with_lines_in_cents_and_skips_what_does_not_fit(): void
    {
        $this->seedOldOrder();
        // A line of an article that is not here, a double line, an order of an unknown supplier and an automatic proposal.
        $this->oldLine('0193a1c2-7d4e-7f00-8a00-00000000c101', self::ORDER, '0193a1c2-7d4e-7f00-8a00-0000000099ff', 1);
        $this->oldLine('0193a1c2-7d4e-7f00-8a00-00000000c102', self::ORDER, $this->articleId, 5);
        $this->oldOrder('0193a1c2-7d4e-7f00-8a00-00000000d002', 'IO2026-0002', ['supplier_id' => '0193a1c2-7d4e-7f00-8a00-0000000099aa']);
        $this->oldOrder('0193a1c2-7d4e-7f00-8a00-00000000d003', 'IO2026-0003', ['origin' => 'voorstel', 'status' => 'concept']);
        $this->oldLine('0193a1c2-7d4e-7f00-8a00-00000000c103', '0193a1c2-7d4e-7f00-8a00-00000000d003', $this->articleId, 3);
        $this->oldOrder('0193a1c2-7d4e-7f00-8a00-00000000d004', 'IO2026-0004', ['origin' => 'klantorder', 'status' => 'besteld']);
        $this->oldLine('0193a1c2-7d4e-7f00-8a00-00000000c104', '0193a1c2-7d4e-7f00-8a00-00000000d004', $this->otherArticleId, 2.5, 3.456, 1);

        $this->import()->assertSuccessful();

        $this->assertSame(['IO2026-0001', 'IO2026-0004'], PurchaseOrder::query()->orderBy('number')->pluck('number')->all());
        $order = PurchaseOrder::query()->findOrFail(self::ORDER);
        $this->assertSame('besteld', $order->status);
        $this->assertSame('2026-12-24', $order->expected_on?->format('Y-m-d'));
        $this->assertSame('Bevestiging 123', $order->supplier_reference);
        $line = PurchaseOrderLine::query()->where('order_id', self::ORDER)->sole();
        $this->assertSame(1234, $line->unit_cost_cents);
        $this->assertSame('10.0000', $line->quantity);
        $this->assertSame('4.0000', $line->received_quantity);
        $this->assertSame('handmatig', PurchaseOrder::query()->findOrFail('0193a1c2-7d4e-7f00-8a00-00000000d004')->origin);
        $second = PurchaseOrderLine::query()->where('order_id', '0193a1c2-7d4e-7f00-8a00-00000000d004')->sole();
        $this->assertSame(346, $second->unit_cost_cents);
    }

    public function test_freight_on_the_slip_comes_along_in_cents(): void
    {
        DB::statement('alter table oude_app_test.purchase_orders add column freight_amount numeric, add column freight_note text');
        $this->seedOldOrder();
        DB::table('oude_app_test.purchase_orders')->where('id', self::ORDER)->update(['freight_amount' => 45.5, 'freight_note' => 'Op de pakbon']);

        $this->import()->assertSuccessful();

        $order = PurchaseOrder::query()->findOrFail(self::ORDER);
        $this->assertSame([4550, 'Op de pakbon'], [$order->freight_cents, $order->freight_note]);
    }

    public function test_the_manufacturer_name_and_note_of_a_line_come_along(): void
    {
        DB::statement('alter table oude_app_test.purchase_order_lines add column supplier_product_name text, add column supplier_note text');
        $this->seedOldOrder();
        DB::table('oude_app_test.purchase_order_lines')->update(['supplier_product_name' => 'Terugstroombeveiliging (fabrikant)', 'supplier_note' => 'Graag per doos verpakken']);

        $this->import()->assertSuccessful();

        $line = PurchaseOrderLine::query()->where('order_id', self::ORDER)->sole();
        $this->assertSame(['Terugstroombeveiliging (fabrikant)', 'Graag per doos verpakken'], [$line->supplier_product_name, $line->supplier_note]);
    }

    public function test_a_later_start_fills_line_fields_and_takes_the_supplier_pdf_once(): void
    {
        // The first import on live: the lines came without manufacturer name and note.
        $this->seedOldOrder();
        $this->import(['--auto' => true])->assertSuccessful();
        DB::statement('alter table oude_app_test.purchase_order_lines add column supplier_product_name text, add column supplier_note text');
        DB::table('oude_app_test.purchase_order_lines')->update(['supplier_product_name' => 'Terugstroombeveiliging (fabrikant)', 'supplier_note' => 'Graag per doos verpakken']);
        $key = random_bytes(32);
        $documentId = '0193a1c2-7d4e-7f00-8a00-00000000d001';
        $pdf = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
        DB::unprepared('CREATE TABLE oude_app_test.purchase_order_documents (id uuid, tenant_id uuid, order_id uuid, name text, kind text, pages bigint, size bigint, content_hash text, data text, created_by text, created_at timestamptz)');
        DB::table('oude_app_test.purchase_order_documents')->insert([
            'id' => $documentId, 'tenant_id' => self::OLD_TENANT, 'order_id' => self::ORDER, 'name' => 'bevestiging.pdf', 'kind' => 'overig', 'pages' => 1,
            'size' => strlen($pdf), 'content_hash' => hash('sha256', $pdf), 'created_by' => 'piet', 'created_at' => '2026-12-01T10:00:00Z',
            'data' => LegacyWorkOrderImport::sealFile($pdf, $key, self::OLD_TENANT.':order-pdf:'.$documentId),
        ]);
        (new Settings)->forget('purchaseExtrasImport');

        // Without the key the PDF waits and the step is not remembered; the line fields are filled already.
        config(['database.legacy_master_key_file' => '']);
        $this->import(['--auto' => true])->assertSuccessful();
        $line = PurchaseOrderLine::query()->where('order_id', self::ORDER)->firstOrFail();
        $this->assertSame(['Terugstroombeveiliging (fabrikant)', 'Graag per doos verpakken'], [$line->supplier_product_name, $line->supplier_note]);
        $this->assertFalse((new Settings)->isStored('purchaseExtrasImport'));

        $keyFile = (string) tempnam(sys_get_temp_dir(), 'sleutel');
        file_put_contents($keyFile, bin2hex($key));
        config(['database.legacy_master_key_file' => $keyFile]);
        $this->import(['--auto' => true])->assertSuccessful();
        unlink($keyFile);

        $document = PurchaseOrderDocument::query()->findOrFail($documentId);
        $this->assertSame(self::ORDER, $document->order_id);
        $this->assertSame($pdf, Crypt::decryptString($document->data));
        $this->assertTrue((new Settings)->isStored('purchaseExtrasImport'));

        // A note changed here is never overwritten, and the step runs once.
        PurchaseOrderLine::query()->whereKey($line->id)->update(['supplier_note' => 'Eigen notitie']);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame('Eigen notitie', PurchaseOrderLine::query()->findOrFail($line->id)->supplier_note);
    }

    public function test_an_order_for_a_customer_order_keeps_delivery_tracking_and_mail(): void
    {
        DB::statement('alter table oude_app_test.purchase_orders add column web_order_id uuid, add column delivery_kind text, add column delivery_to text,
            add column tracking_code text, add column tracking_at timestamptz, add column tracking_mailed_at timestamptz, add column mail_sent_at timestamptz, add column mail_sent_to text');
        $this->seedOldOrder();
        DB::table('oude_app_test.purchase_orders')->where('id', self::ORDER)->update([
            'origin' => 'klantorder', 'web_order_id' => '0193a1c2-7d4e-7f00-8a00-00000000e001', 'delivery_kind' => 'klant',
            'delivery_to' => '{"kind":"klant","name":"Jan Tuin","street":"Dorpsstraat 1","postcode":"8071AA","city":"Nunspeet","country":"NL"}',
            'tracking_code' => '3SABC', 'tracking_at' => '2026-12-01 10:00:00+00', 'tracking_mailed_at' => '2026-12-01 10:01:00+00',
            'mail_sent_at' => '2026-11-30 09:00:00+00', 'mail_sent_to' => 'orders@bosta.test',
        ]);

        $this->import()->assertSuccessful();

        // The webshop orders come over later (Melding: TAK-0199): the link waits, the order stays a customer order.
        $order = PurchaseOrder::query()->findOrFail(self::ORDER);
        $this->assertSame(['klantorder', null], [$order->origin, $order->web_order_id]);
        $this->webOrderRow('0193a1c2-7d4e-7f00-8a00-00000000e001');
        $this->assertSame(1, LegacyLinks::restore(LegacySchema::fromConfig(), self::OLD_TENANT, app(Tenancy::class)->id()));

        $order = PurchaseOrder::query()->findOrFail(self::ORDER);
        $this->assertSame(['klantorder', '0193a1c2-7d4e-7f00-8a00-00000000e001', 'klant', '3SABC', 'orders@bosta.test'], [$order->origin, $order->web_order_id, $order->delivery_kind, $order->tracking_code, $order->mail_sent_to]);
        $this->assertEquals(['name' => 'Jan Tuin', 'street' => 'Dorpsstraat 1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'], $order->delivery_to);
        $this->assertNotNull($order->tracking_mailed_at);
        $this->assertNotNull($order->mail_sent_at);
    }

    public function test_a_second_run_changes_nothing_and_never_overwrites(): void
    {
        $this->seedOldOrder();
        $this->import()->assertSuccessful();
        PurchaseOrder::query()->findOrFail(self::ORDER)->forceFill(['notes' => 'in de nieuwe app aangepast'])->save();

        $this->import()->assertSuccessful();

        $this->assertSame(1, PurchaseOrder::query()->count());
        $this->assertSame(1, PurchaseOrderLine::query()->count());
        $this->assertSame('in de nieuwe app aangepast', PurchaseOrder::query()->findOrFail(self::ORDER)->notes);
    }

    public function test_dismissals_price_lists_and_list_prices_come_along(): void
    {
        DB::table('oude_app_test.purchase_proposal_dismissals')->insert(['tenant_id' => self::OLD_TENANT, 'item_id' => $this->articleId, 'dismissed_at' => '2026-11-01T10:00:00Z']);
        DB::table('oude_app_test.supplier_price_lists')->insert(['id' => '0193a1c2-7d4e-7f00-8a00-00000000b001', 'tenant_id' => self::OLD_TENANT, 'supplier_id' => self::SUPPLIER,
            'file_name' => 'prijslijst.xlsx', 'changed' => 4, 'added' => 1, 'skipped' => 2, 'created_at' => '2026-11-02T10:00:00Z']);
        DB::table('oude_app_test.supplier_price_changes')->insert(['id' => '0193a1c2-7d4e-7f00-8a00-00000000b101', 'tenant_id' => self::OLD_TENANT, 'supplier_id' => self::SUPPLIER,
            'item_id' => $this->articleId, 'effective_on' => '2027-01-01', 'supplier_sku' => 'B-20', 'gross_price' => 12, 'discount_pct' => 15, 'cost_price' => 10.2, 'created_at' => '2026-11-02T10:00:00Z']);
        DB::table('oude_app_test.supplier_discount_rules')->insert([
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000b201', 'tenant_id' => self::OLD_TENANT, 'supplier_id' => self::SUPPLIER, 'category_id' => null, 'item_id' => $this->otherArticleId, 'discount_pct' => 22.5, 'created_at' => '2026-11-02T10:00:00Z'],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000b202', 'tenant_id' => self::OLD_TENANT, 'supplier_id' => self::SUPPLIER, 'category_id' => '0193a1c2-7d4e-7f00-8a00-00000000b2ff', 'item_id' => null, 'discount_pct' => 10, 'created_at' => '2026-11-02T10:00:00Z'],
        ]);
        DB::table('oude_app_test.item_suppliers')->insert([
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000a001', 'tenant_id' => self::OLD_TENANT, 'item_id' => $this->articleId, 'supplier_id' => self::SUPPLIER, 'cost_price' => 8.5, 'gross_price' => 10, 'discount_pct' => 15, 'price_list_at' => '2026-11-02T10:00:00Z'],
            ['id' => '0193a1c2-7d4e-7f00-8a00-00000000a002', 'tenant_id' => self::OLD_TENANT, 'item_id' => $this->otherArticleId, 'supplier_id' => self::SUPPLIER, 'cost_price' => 5, 'gross_price' => null, 'discount_pct' => null, 'price_list_at' => null],
        ]);

        $this->import()->assertSuccessful();

        $this->assertSame(1, ProposalDismissal::query()->where('article_id', $this->articleId)->count());
        $price = SupplierPrice::query()->sole();
        $this->assertSame(850, $price->cost_price_cents);
        $this->assertSame(1000, $price->gross_price_cents);
        $this->assertSame('15.00', $price->discount_pct);
        $this->assertSame(1, DB::table('supplier_price_lists')->where('file_name', 'prijslijst.xlsx')->count());
        $change = SupplierPriceChange::query()->sole();
        $this->assertSame(1020, $change->cost_price_cents);
        $this->assertSame('2027-01-01', $change->effective_on->toDateString());
        // The rule for the article comes along; the one for a category that is not here is left out.
        $rule = SupplierDiscountRule::query()->sole();
        $this->assertSame($this->otherArticleId, $rule->article_id);
        $this->assertSame('22.50', $rule->discount_pct);
    }

    public function test_auto_runs_once_and_waits_for_the_articles(): void
    {
        $this->seedOldOrder();
        Article::query()->delete();

        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, PurchaseOrder::query()->count());
        $this->assertFalse((new Settings)->isStored('purchasingImport'));

        $this->articleId = $this->article('KBI.20.12')->id;
        DB::table('oude_app_test.purchase_order_lines')->update(['item_id' => $this->articleId]);
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(1, PurchaseOrder::query()->count());
        $this->assertTrue((new Settings)->isStored('purchasingImport'));

        PurchaseOrder::query()->delete();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, PurchaseOrder::query()->count());
    }

    private function seedOldOrder(): void
    {
        $this->oldOrder(self::ORDER, 'IO2026-0001', ['status' => 'besteld', 'expected_date' => '2026-12-24', 'supplier_reference' => 'Bevestiging 123', 'notes' => "regel\r\n"]);
        $this->oldLine('0193a1c2-7d4e-7f00-8a00-00000000c001', self::ORDER, $this->articleId, 10, 12.34, 4);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function oldOrder(string $id, string $number, array $extra = []): void
    {
        DB::table('oude_app_test.purchase_orders')->insert([
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'number' => $number, 'supplier_id' => self::SUPPLIER, 'status' => 'concept', 'origin' => 'handmatig',
            'expected_date' => '', 'supplier_reference' => '', 'notes' => '', 'created_by' => '', 'created_at' => '2026-11-01T09:00:00Z', 'updated_at' => '2026-11-01T09:00:00Z',
            'ordered_at' => null, 'closed_at' => null, ...$extra,
        ]);
    }

    private function oldLine(string $id, string $orderId, string $articleId, float $quantity, ?float $cost = null, float $received = 0): void
    {
        DB::table('oude_app_test.purchase_order_lines')->insert([
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'order_id' => $orderId, 'item_id' => $articleId, 'position' => 0, 'code' => 'KBI', 'name' => 'Koppeling',
            'unit' => 'st', 'supplier_sku' => 'B-1', 'qty' => $quantity, 'unit_cost' => $cost, 'received_qty' => $received,
        ]);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options = []): PendingCommand
    {
        $command = $this->artisan('inkoop:import-oud', $options);
        $this->assertInstanceOf(PendingCommand::class, $command);

        return $command;
    }
}
