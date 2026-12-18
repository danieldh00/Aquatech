<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Articles\Article;
use App\Domains\Klanten\Customer;
use App\Domains\Klanten\CustomerDirectory;
use App\Domains\Settings\Settings;
use App\Domains\Status\Takeover;
use App\Domains\Stock\StockReservation;
use App\Domains\Webshop\Orders\LegacyOrderImporter;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Orders\WebOrderPayment;
use App\Support\Legacy\LegacySchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/** webshop:import-oud reads a fake old schema inside the transaction of the test, with representative and odd old shapes. */
final class LegacyOrderImportTest extends TestCase
{
    use RefreshDatabase;
    use WebshopTestHelpers;

    private const string OLD_TENANT = '0193a1c2-7d4e-7f00-8a00-00000000f001';

    private const string CUSTOMER = '0193a1c2-7d4e-7f00-8a00-00000000c001';

    private const string ITEM = '0193a1c2-7d4e-7f00-8a00-00000000a001';

    private const string GUEST_HASH = 'a3f1c2d4e5b6a7980123456789abcdef0123456789abcdef0123456789abcdef';

    private const string PAID = '0193a1c2-7d4e-7f00-8a00-0000000000b1';

    private const string GUEST = '0193a1c2-7d4e-7f00-8a00-0000000000b2';

    private const string QUOTE = '0193a1c2-7d4e-7f00-8a00-0000000000b3';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.legacy_schema' => 'oude_app_test']);
        DB::statement('create schema oude_app_test');
        DB::statement('create table oude_app_test.tenants (id uuid primary key, slug text, environment text, parent_id uuid, created_at timestamptz)');
        DB::statement('create table oude_app_test.web_orders (id uuid primary key, tenant_id uuid, number text, user_id uuid, status text, customer_name text, email text,
            total numeric(14,2), data jsonb, created_at timestamptz, updated_at timestamptz, archived_at timestamptz)');
        DB::table('oude_app_test.tenants')->insert(['id' => self::OLD_TENANT, 'slug' => 'aquatech', 'environment' => 'live', 'parent_id' => null, 'created_at' => '2026-01-01T00:00:00Z']);

        $this->oldOrder(self::PAID, 'WEB-2026-0001', 'afgerond', self::CUSTOMER, 'Bosch BV', [
            'lines' => [
                ['itemId' => self::ITEM, 'code' => 'UD.KBI.20@DOOS', 'baseCode' => 'UD.KBI.20', 'stockPer' => 10, 'itemName' => 'Koppeling 20', 'name' => 'Koppeling 20 – Doos (10 st)', 'unit' => 'Doos',
                    'qty' => 2, 'unitExcl' => 100.0, 'vatRate' => 21, 'unitIncl' => 121.0, 'lineTotal' => 242.0, 'lineExcl' => 200.0],
                ['itemId' => '', 'code' => 'oud-1', 'name' => 'Oud artikel', 'unit' => 'st', 'qty' => 3, 'unitExcl' => 1.0, 'vatRate' => 9, 'unitIncl' => 1.09, 'lineTotal' => 3.27],
            ],
            'customer' => ['name' => 'J. Bosch', 'company' => 'Bosch BV', 'email' => 'Info@Bosch.example', 'phone' => '0612345678'],
            'address' => ['street' => 'Hoofdstraat 12 A', 'postcode' => '8071 AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'billingAddress' => ['street' => 'Kade 3', 'postcode' => '8071 BB', 'city' => 'Nunspeet', 'country' => 'NL'],
            'shipping' => ['method' => 'dpd', 'label' => 'DPD', 'price' => 6.05, 'priceExcl' => 5.0, 'vatRate' => 21, 'eta' => ['text' => '1-2 dagen', 'min' => 1, 'max' => 2, 'dayType' => 'calendar', 'indicative' => true]],
            'customerGroup' => 'zakelijk', 'payment' => 'online',
            'pay' => ['provider' => 'mollie', 'status' => 'betaald', 'id' => 'tr_second', 'ids' => ['tr_first', 'tr_second'], 'paidAt' => '2026-03-02T10:00:00Z', 'checkoutUrl' => 'https://mollie.example/x'],
            'totals' => ['total' => 251.32, 'byRate' => [['rate' => 21, 'excl' => 205.0, 'vat' => 43.05, 'incl' => 248.05], ['rate' => 9, 'excl' => 3.0, 'vat' => 0.27, 'incl' => 3.27]]],
            'note' => 'Graag voor 12 uur',
        ], '2026-03-01T09:00:00Z', 251.32);
        $this->oldOrder(self::GUEST, 'WEB-2026-0002', 'geannuleerd', null, 'Gast', [
            'lines' => [['itemId' => 'bestaat-niet', 'code' => 'LOS.1', 'name' => 'Los artikel', 'unit' => 'm', 'qty' => 1, 'unitExcl' => 10.0, 'vatRate' => 21, 'unitIncl' => 12.1, 'lineTotal' => 12.1]],
            'customer' => ['name' => 'Gast Gastman', 'company' => '', 'email' => 'gast@example.nl', 'phone' => ''],
            'address' => ['street' => 'Dorpsweg', 'postcode' => '1234 AB', 'city' => 'Dorp', 'country' => 'BE'],
            'shipping' => ['method' => 'pallet', 'price' => 0, 'priceExcl' => 0, 'vatRate' => 21],
            'payment' => 'online', 'pay' => ['status' => 'open', 'id' => 'tr_open', 'ids' => ['tr_open'], 'checkoutUrl' => 'https://mollie.example/y'],
            'guest' => ['hash' => self::GUEST_HASH, 'sealed' => 'v1:onleesbaar'],
            'totals' => ['total' => 12.1, 'byRate' => [['rate' => 21, 'excl' => 10.0, 'vat' => 2.1, 'incl' => 12.1]]],
            'history' => [['at' => '2026-03-05T08:00:00Z', 'status' => 'nieuw', 'by' => 'Gast'], ['at' => '2026-03-06T08:00:00Z', 'status' => 'geannuleerd', 'by' => 'Beheer']],
        ], '2026-03-05T08:00:00Z', 12.1);
        // From a quote: no shipping, no email in the row, a fractional line, a line without quantity, an unknown customer.
        $this->oldOrder(self::QUOTE, 'WEB-2026-0003', 'bogus', '0193a1c2-7d4e-7f00-8a00-0000000000ff', 'Offerte klant', [
            'lines' => [
                ['itemId' => '', 'code' => '', 'name' => 'Arbeid', 'unit' => 'uur', 'qty' => 2.5, 'unitExcl' => 50.0, 'vatRate' => 21, 'unitIncl' => 60.5, 'lineTotal' => 151.25, 'lineExcl' => 125.0],
                ['itemId' => '', 'code' => 'X', 'name' => 'Nul', 'unit' => 'st', 'qty' => 0, 'lineTotal' => 0],
                'rommel',
            ],
            'customer' => ['name' => 'Offerte Klant', 'email' => 'offerte@example.nl'],
            'address' => [], 'shipping' => null, 'payment' => 'op rekening', 'customerGroup' => '', 'quote' => ['id' => 'q1', 'number' => 'OF2026-0001'],
            'totals' => ['total' => 151.25],
        ], '2026-04-01T08:00:00Z', 151.25);
        DB::table('oude_app_test.web_orders')->insert(['id' => '0193a1c2-7d4e-7f00-8a00-0000000000b4', 'tenant_id' => self::OLD_TENANT, 'number' => 'WEB-2026-0004', 'status' => 'nieuw',
            'customer_name' => 'Kapot', 'email' => '', 'total' => 1, 'data' => json_encode(['a', 'b']), 'created_at' => '2026-04-02T08:00:00Z', 'updated_at' => '2026-04-02T08:00:00Z']);
    }

    private function article(string $id = self::ITEM): Article
    {
        $article = new Article;
        $article->forceFill(['id' => $id, 'code' => 'UD.KBI.20', 'name' => 'Koppeling 20', 'unit' => 'st', 'vat_rate' => 21, 'sale_price_cents' => 1000])->save();

        return $article;
    }

    private function knownCustomer(): void
    {
        $this->customer('zakelijk', ['id' => self::CUSTOMER, 'name' => 'J. Bosch']);
    }

    /**
     * @return array<string, int>
     */
    private function importOrders(bool $dryRun = false): array
    {
        return app(LegacyOrderImporter::class)->run(LegacySchema::fromConfig(), self::OLD_TENANT, $dryRun);
    }

    public function test_orders_are_copied_with_cents_links_and_statuses(): void
    {
        $this->article();
        $this->knownCustomer();

        $counts = $this->importOrders();

        $this->assertSame(4, $counts['orders_found']);
        $this->assertSame(3, $counts['orders_created']);
        $this->assertSame(1, $counts['orders_unreadable']);
        $paid = WebOrder::query()->findOrFail(self::PAID);
        $this->assertSame('WEB-2026-0001', $paid->number);
        $this->assertSame(self::CUSTOMER, $paid->customer_id);
        $this->assertSame('verzonden', $paid->status);
        $this->assertSame('zakelijk', $paid->customer_group);
        $this->assertTrue($paid->prices_excl);
        $this->assertSame('online', $paid->payment_method);
        $this->assertSame('betaald', $paid->pay_status);
        $this->assertSame('2026-03-02T10:00:00+00:00', $paid->paid_at?->toIso8601String());
        $this->assertSame('J. Bosch', $paid->name);
        $this->assertSame('info@bosch.example', $paid->email);
        $this->assertSame('dpd', $paid->shipping_method);
        $this->assertEquals(['text' => '1-2 dagen', 'min' => 1, 'max' => 2, 'day_type' => 'calendar'], $paid->eta);
        $this->assertSame(500, $paid->shipping_excl_cents);
        $this->assertSame(105, $paid->shipping_vat_cents);
        $this->assertSame(25132, $paid->total_incl_cents);
        $this->assertSame(20800, $paid->excl_cents);
        $this->assertSame($paid->total_incl_cents, $paid->excl_cents + $paid->vat_cents);
        $this->assertSame('Hoofdstraat', $paid->address['street']);
        $this->assertSame('12 A', $paid->address['house_number']);
        $this->assertSame('Bosch BV', $paid->address['company']);
        $this->assertSame('Kade', $paid->billing_address['street'] ?? null);
        $this->assertSame('Graag voor 12 uur', $paid->note);
        $this->assertSame('2026-03-01T09:00:00+00:00', $paid->created_at?->toIso8601String());

        $lines = WebOrderLine::query()->where('web_order_id', self::PAID)->orderBy('position')->get();
        $this->assertCount(2, $lines);
        $this->assertSame(self::ITEM, $lines[0]->article_id);
        $this->assertSame('UD.KBI.20@DOOS', $lines[0]->code);
        $this->assertSame('UD.KBI.20', $lines[0]->base_code);
        $this->assertSame(10, $lines[0]->stock_per);
        $this->assertSame([2, 10000, 12100, 20000, 24200], [$lines[0]->qty, $lines[0]->unit_excl_cents, $lines[0]->unit_incl_cents, $lines[0]->line_excl_cents, $lines[0]->line_incl_cents]);
        $this->assertNull($lines[1]->article_id);
        $this->assertSame('oud-1', $lines[1]->base_code);
        $this->assertSame(300, $lines[1]->line_excl_cents);
        $this->assertSame(327, $lines[1]->line_incl_cents);

        $payments = WebOrderPayment::query()->where('web_order_id', self::PAID)->orderBy('provider_id')->get();
        $this->assertSame(['tr_first' => 'expired', 'tr_second' => 'paid'], $payments->pluck('status', 'provider_id')->all());
        $this->assertNull($payments[0]->checkout_url);
        $this->assertSame(25132, $payments[0]->amount_cents);
    }

    public function test_a_guest_order_keeps_its_token_hash_and_a_cancelled_order_its_moment(): void
    {
        $this->importOrders();

        $guest = WebOrder::query()->findOrFail(self::GUEST);
        $this->assertNull($guest->customer_id);
        $this->assertSame(self::GUEST_HASH, $guest->guest_token_hash);
        $this->assertSame('geannuleerd', $guest->status);
        $this->assertSame('2026-03-06T08:00:00+00:00', $guest->cancelled_at?->toIso8601String());
        $this->assertSame('open', $guest->pay_status);
        $this->assertSame('BE', $guest->address['country']);
        $this->assertSame('pallet', $guest->shipping_method);
        $this->assertNull($guest->eta);
        $this->assertSame(1210, $guest->total_incl_cents);
        $this->assertSame('expired', WebOrderPayment::query()->where('provider_id', 'tr_open')->value('status'));
        $this->assertNull(WebOrderLine::query()->where('web_order_id', self::GUEST)->value('article_id'));
    }

    public function test_odd_old_shapes_are_copied_without_changing_the_total(): void
    {
        $counts = $this->importOrders();

        $quote = WebOrder::query()->findOrFail(self::QUOTE);
        $this->assertSame('nieuw', $quote->status);
        $this->assertNull($quote->customer_id);
        $this->assertSame('rekening', $quote->payment_method);
        $this->assertNull($quote->pay_status);
        $this->assertSame('eigen', $quote->shipping_method);
        $this->assertSame(0, $quote->shipping_excl_cents);
        $this->assertSame('offerte@example.nl', $quote->email);
        $this->assertSame(15125, $quote->total_incl_cents);
        $this->assertSame('NL', $quote->address['country']);
        $lines = WebOrderLine::query()->where('web_order_id', self::QUOTE)->get();
        $this->assertCount(1, $lines);
        $this->assertSame(1, $lines[0]->qty);
        $this->assertSame('Arbeid (2,5 uur)', $lines[0]->name);
        $this->assertSame([12500, 15125], [$lines[0]->line_excl_cents, $lines[0]->line_incl_cents]);
        $this->assertSame(2, $counts['lines_dropped']);
        $this->assertSame(1, $counts['lines_fractional']);
        $this->assertSame(2, $counts['customers_unlinked']);
    }

    public function test_running_again_creates_no_duplicates_and_links_what_was_missing(): void
    {
        $this->importOrders();
        $this->assertNull(WebOrder::query()->findOrFail(self::PAID)->customer_id);

        $this->article();
        $this->knownCustomer();
        $again = $this->importOrders();

        $this->assertSame(0, $again['orders_created']);
        $this->assertSame(3, $again['orders_existing']);
        $this->assertSame(1, $again['orders_relinked']);
        $this->assertSame(3, WebOrder::query()->count());
        $this->assertSame(4, WebOrderLine::query()->count());
        $this->assertSame(3, WebOrderPayment::query()->count());
        $this->assertSame(self::CUSTOMER, WebOrder::query()->findOrFail(self::PAID)->customer_id);
        $this->assertSame(self::ITEM, WebOrderLine::query()->where('web_order_id', self::PAID)->where('code', 'UD.KBI.20@DOOS')->value('article_id'));
    }

    public function test_an_article_is_found_by_code_or_old_number_when_the_item_id_is_gone(): void
    {
        $this->article('0193a1c2-7d4e-7f00-8a00-00000000a002');
        DB::table('oude_app_test.web_orders')->where('id', self::PAID)->update(['data' => DB::raw("jsonb_set(data, '{lines,0,itemId}', '\"verdwenen\"')")]);

        $this->importOrders();

        $this->assertSame(
            Article::query()->where('code', 'UD.KBI.20')->value('id'),
            WebOrderLine::query()->where('web_order_id', self::PAID)->where('stock_per', 10)->value('article_id'),
        );
    }

    public function test_dry_run_stores_nothing_and_a_number_clash_is_skipped(): void
    {
        $this->assertSame(3, $this->importOrders(true)['orders_created']);
        $this->assertSame(0, WebOrder::query()->count());

        $other = new WebOrder;
        $other->forceFill([
            'number' => 'WEB-2026-0002', 'customer_group' => 'particulier', 'payment_method' => 'rekening', 'name' => 'Nieuw', 'email' => 'n@example.nl', 'address' => [],
            'shipping_method' => 'dpd', 'prices_excl' => false, 'excl_cents' => 0, 'vat_cents' => 0, 'total_incl_cents' => 0,
        ])->save();
        $counts = $this->importOrders();

        $this->assertSame(1, $counts['number_clashes']);
        $this->assertSame(3, WebOrder::query()->count());
    }

    public function test_reservations_of_the_old_app_come_with_their_order_and_not_for_a_skipped_one(): void
    {
        $this->article();
        // The stock import ran before the orders: their reservations waited for them (Melding: TAK-0199).
        DB::statement('create table oude_app_test.stock_reservations (tenant_id uuid, item_id uuid, work_order_id uuid, web_order_id uuid, qty numeric, updated_at timestamptz)');
        foreach ([self::PAID, self::GUEST, '0193a1c2-7d4e-7f00-8a00-0000000000b4'] as $orderId) {
            DB::table('oude_app_test.stock_reservations')->insert(['tenant_id' => self::OLD_TENANT, 'item_id' => self::ITEM, 'work_order_id' => null, 'web_order_id' => $orderId, 'qty' => 2, 'updated_at' => '2026-12-01T09:00:00Z']);
        }
        $other = new WebOrder;
        $other->forceFill([
            'number' => 'WEB-2026-0002', 'customer_group' => 'particulier', 'payment_method' => 'rekening', 'name' => 'Nieuw', 'email' => 'n@example.nl', 'address' => [],
            'shipping_method' => 'dpd', 'prices_excl' => false, 'excl_cents' => 0, 'vat_cents' => 0, 'total_incl_cents' => 0,
        ])->save();

        $counts = $this->importOrders();

        // GUEST clashes on its number, b4 is unreadable: their reservations never come; the imported order gets its own.
        $this->assertSame(1, $counts['reservations_restored']);
        $this->assertSame([self::PAID], StockReservation::query()->pluck('web_order_id')->all());
    }

    public function test_known_customers_ignore_ids_that_are_no_uuid(): void
    {
        $this->knownCustomer();

        // Old test data used ids like 'u1'; PostgreSQL would refuse them in a uuid comparison.
        $this->assertSame([self::CUSTOMER => true], app(CustomerDirectory::class)->known([self::CUSTOMER, 'u1', '', 'klant-7']));
        $this->assertSame([], app(CustomerDirectory::class)->known(['u1']));
    }

    public function test_a_group_is_never_linked_and_a_paid_order_without_payment_id_is_reported(): void
    {
        $group = $this->article('0193a1c2-7d4e-7f00-8a00-00000000a003');
        $group->forceFill(['is_group' => true])->save();
        DB::table('oude_app_test.web_orders')->where('id', self::PAID)->update(['data' => DB::raw("jsonb_set(jsonb_set(data, '{lines,0,itemId}', '\"0193a1c2-7d4e-7f00-8a00-00000000a003\"'), '{pay}', '{\"status\":\"betaald\"}')")]);

        $counts = $this->importOrders();

        $this->assertNull(WebOrderLine::query()->where('web_order_id', self::PAID)->where('stock_per', 10)->value('article_id'));
        $this->assertSame(1, $counts['payments_missing']);
        $this->assertSame('betaald', WebOrder::query()->findOrFail(self::PAID)->pay_status);
        $this->assertSame(0, WebOrderPayment::query()->where('web_order_id', self::PAID)->count());
    }

    public function test_the_same_guest_token_is_stored_once(): void
    {
        $this->importOrders();
        $this->assertSame(1, WebOrder::query()->where('guest_token_hash', self::GUEST_HASH)->count());
        DB::table('oude_app_test.web_orders')->where('id', self::QUOTE)->update(['data' => DB::raw("data || jsonb_build_object('guest', jsonb_build_object('hash', '".self::GUEST_HASH."'))")]);
        WebOrder::query()->whereKey(self::QUOTE)->delete();

        $counts = $this->importOrders();

        $this->assertSame(1, $counts['guest_links_dropped']);
        $this->assertSame(1, WebOrder::query()->where('guest_token_hash', self::GUEST_HASH)->count());
    }

    public function test_auto_waits_for_customers_and_articles_and_then_runs_once(): void
    {
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(0, WebOrder::query()->count());
        $this->assertFalse((new Settings)->isStored('webshopImport'));

        $this->article();
        $this->knownCustomer();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(3, WebOrder::query()->count());
        $this->assertTrue((new Settings)->isStored('webshopImport'));

        WebOrder::query()->whereKey(self::GUEST)->delete();
        $this->import(['--auto' => true])->assertSuccessful();
        $this->assertSame(2, WebOrder::query()->count());
    }

    public function test_a_failing_auto_run_is_shown_in_the_takeover_and_tried_again(): void
    {
        $this->article();
        $this->knownCustomer();
        DB::statement('alter table oude_app_test.web_orders drop column number');

        $this->import(['--auto' => true])->assertSuccessful();

        $settings = new Settings;
        $this->assertFalse($settings->isStored('webshopImport'));
        $this->assertArrayHasKey('webshop', $settings->array('takeoverFailures'));
        $this->assertSame('webshop', collect((new Takeover)->steps())->firstWhere('state', 'failed')['key'] ?? null);

        DB::statement('alter table oude_app_test.web_orders add column number text');
        DB::statement("update oude_app_test.web_orders set number = 'WEB-' || substr(id::text, 30)");
        $this->import(['--auto' => true])->assertSuccessful();
        $after = new Settings;
        $this->assertTrue($after->isStored('webshopImport'));
        $this->assertArrayNotHasKey('webshop', $after->array('takeoverFailures'));
    }

    public function test_the_command_reports_and_never_fails_without_an_old_database(): void
    {
        $this->import(['--dry-run' => true])->assertSuccessful()->expectsOutputToContain('Proefrun');
        $this->assertSame(0, WebOrder::query()->count());

        DB::statement('drop table oude_app_test.web_orders');
        $this->import(['--auto' => true])->assertSuccessful();
        $this->import([])->assertSuccessful()->expectsOutputToContain('niets te doen');
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function import(array $options): PendingCommand
    {
        $command = $this->artisan('webshop:import-oud', $options);
        assert($command instanceof PendingCommand);

        return $command;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function oldOrder(string $id, string $number, string $status, ?string $userId, string $name, array $data, string $createdAt, float $total): void
    {
        DB::table('oude_app_test.web_orders')->insert([
            'id' => $id, 'tenant_id' => self::OLD_TENANT, 'number' => $number, 'user_id' => $userId, 'status' => $status, 'customer_name' => $name,
            'email' => is_array($data['customer'] ?? null) && is_string($data['customer']['email'] ?? null) ? $data['customer']['email'] : '', 'total' => $total, 'data' => json_encode($data), 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }
}
