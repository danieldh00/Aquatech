<?php

namespace Tests\Feature\Domains\Team;

use App\Domains\Articles\Category;
use App\Domains\Inquiries\Inquiries;
use App\Domains\Inquiries\Inquiry;
use App\Domains\Klanten\Debtor;
use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\Shipments\Transport\TransportOrder;
use App\Domains\ServiceRequests\ServiceRequest;
use App\Domains\Team\Rights;
use App\Domains\Website\Models\Page;
use App\Models\User;
use App\Support\Http\OwnThrottle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\Support\PdfText;
use Tests\Support\WorkbookText;
use Tests\TestCase;

/**
 * Sensitive data is left out on the server (ADR 0168, Melding: TAK-0338): a user without `gegevens.<group>` gets no such
 * field from any endpoint, export or search. The first test walks through every GET address with the fixed test data, so
 * a new endpoint that gives a cost price or margin away fails here without a test of its own.
 */
final class SensitiveDataTest extends TestCase
{
    use RefreshDatabase;

    /** Names that look like a purchase price or a margin. */
    private const string COST_OR_MARGIN = '/cost|margin|marge|markup|purchase_price|profit|landed|freight|price_factor|default_factor|value_cents|value_\w+_cents|discount_pct/i';

    /** Look like it, but are a count, a source, the price of an AI call or a state; `other_costs` are lines for the customer. */
    private const array HARMLESS = ['no_cost_lines', 'cost_source', 'freight', 'freight_source', 'cost_eur', 'cost_usd', 'other_costs', 'costing_final'];

    /** What a list in a file names a purchase price or a margin; "Waarde" alone is also the heading of a list of facts. */
    private const string COST_COLUMN = '/^(inkoopprijs|kostprijs|marge|inkoopwaarde|voorraadwaarde|waarde\s+\S)/i';

    /** Addresses that need an answer to a question first. */
    private const array QUERY = [
        'api/admin/archive/list' => 'kind=offertes', 'api/articles/specs/export' => 'category_id={category}', 'api/document-chain' => 'kind=quote&id={quote}',
        'api/orderpick/receipts/lookup' => 'code=TEST', 'api/stock-counts/{count}/blind-lines' => 'location=', 'api/worklog' => 'from=2026-01-01&to=2026-01-31',
        'api/worklog.xlsx' => 'from=2026-01-01&to=2026-01-31', 'api/webshop/sales-shipments/defaults' => 'web_order_id={order}', 'api/workorders/{workOrder}/extras/articles' => 'q=TEST',
    ];

    /**
     * Addresses the walk cannot read, with the reason. An address that refuses (403) needs no line: someone with every right
     * that can be given walks along as well, so what refuses that person too is only for Beheerder. Any other address
     * without a readable answer fails the walk: give it a record in records() or a question in QUERY, or explain it here.
     */
    private const array UNREAD = [
        // A separate login step or token, not the session of a user.
        'api/auth/user/two-factor-qr-code', 'api/auth/user/two-factor-secret-key', 'api/auth/user/two-factor-recovery-codes', 'api/oauth/authorize', 'api/ai-connector/requests/{pendingId}', 'api/backups/latest', 'api/backups/files/{name}', 'api/health', 'api/health/logs', 'api/admin/inquiry-tokens/{site}', 'api/mcp', 'api/mcp-download/{token}', 'api/admin/mail-layout/preview/{token}',
        // A link only the receiver has; what it shows is for that customer.
        'api/public/invoices/{invoice}/pay/{signature}', 'api/public/quote', 'api/public/quote/pdf', 'api/public/quote/terms', 'api/public/appointment', 'api/public/tracking',
        // The portal: closed for every account (TAK-0170), so nobody has a record there.
        'api/portal/invoices/{id}/pdf', 'api/portal/locations/{key}', 'api/portal/quotes/{id}', 'api/portal/quotes/{id}/pdf', 'api/portal/quotes/{id}/terms', 'api/portal/requests/{id}', 'api/portal/requests/{id}/photos/{photo}', 'api/portal/workorders/{id}', 'api/portal/workorders/{id}/photos/{photo}',
        // Asks an outside service.
        'api/address-lookup', 'api/customers/vat-lookup', 'api/visma/options',
        // A picture, a stylesheet or an uploaded file, and the list of files of a receipt (only names, closed without gegevens.inkoopprijzen).
        'api/articles/{article}/image', 'api/articles/{article}/documents/{document}', 'api/mail-logo/{hash}.png', 'api/notes/{note}/photo', 'api/inquiries/{inquiry}/photo', 'api/inquiries/{inquiry}/files/{file}', 'api/purchasing/orders/{order}/photos/{photo}', 'api/orderpick/receipts/{order}/photos/{photo}', 'api/purchasing/shipment-documents/{document}', 'api/quotes/terms-files/{file}', 'api/stock/files/{file}', 'api/stock/files/{owner}/{id}', 'api/service-requests/{id}/photos/{photo}', 'api/theme.css', 'api/webshop/content/images/{image}', 'api/workorders/{workOrder}/photos/{photo}',
        // Only after a step the test data does not take: a restore test, a packing slip of a sent parcel, a changed plan, a
        // plan behind the quote, terms agreed to at the checkout, a free article code, a guest named by address. Someone
        // else's plan answers 404 without the right to see it; the person with every right does read it.
        'api/admin/backups/restore-test/export', 'api/orderpick/orders/{order}/shipments/{shipment}/packing-slip.pdf', 'api/plans/{plan}/history/{entry}', 'api/quotes/{quote}/plan-update',
        'api/webshop/orders/{order}/terms', 'api/articles/code-proposal', 'api/customers/guest-privacy-export', 'api/plans/{plan}',
        // A label of the carrier.
        'api/orderpick/orders/{order}/go/label', 'api/purchasing/transport-orders/{transportOrder}/go/label',
    ];

    private User $admin;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(OwnThrottle::class);
        config(['app.testdata' => true]);
        $this->admin = User::factory()->admin()->create();
        Artisan::call('testdata:vullen');
        $this->actingAs($this->admin);
        $modules = array_fill_keys(array_keys((array) $this->getJson('/api/me')->json('modules')), true);
        $this->putJson('/api/admin/modules', ['flags' => $modules])->assertOk();

        // May view every domain, but none of the sensitive groups. An invoice without amounts does not exist, so not those.
        $view = array_values(array_filter(Rights::forKind('medewerker'), static fn (string $key): bool => ! str_contains($key, 'facturen') && (str_ends_with($key, '.inzien') || str_starts_with($key, 'mobiel.'))));
        $this->viewer = User::factory()->withRights(...$view)->withTwoFactor()->create();
    }

    public function test_no_address_gives_a_purchase_price_margin_or_customer_address_without_the_right(): void
    {
        $ids = $this->records();
        // Also catches an address under a name nobody thought of, such as sent_to.
        $contacts = array_filter(DB::table('customers')->pluck('email')->merge(DB::table('web_orders')->pluck('email'))->unique()->all(), static fn (mixed $email): bool => is_string($email) && $email !== '');
        DB::table('quotes')->update(['owner_id' => $this->viewer->id, 'sent_to' => DB::table('customers')->where('email', '<>', '')->value('email')]);
        DB::table('work_orders')->update(['sent_to' => DB::table('customers')->where('email', '<>', '')->value('email')]);

        $leaks = [];
        foreach ($this->answers($this->viewer, $ids) as $uri => [$keys, $content]) {
            foreach ($contacts as $email) {
                if (str_contains($content, $email)) {
                    $leaks[] = $uri.': address of a customer';
                    break;
                }
            }
            array_push($leaks, ...$this->costOrMargin($uri, $keys));
        }

        $this->assertSame([], $leaks);
    }

    /** Whatever an administrator ticks for a role or a person: purchase prices and margins stay with Beheerder (TAK-0350). */
    public function test_someone_with_every_right_that_can_be_given_still_gets_no_purchase_price_or_margin(): void
    {
        $ids = $this->records();
        $everything = User::factory()->withRights('nieuws.inzien')->withRightChanges([...Rights::forKind(Rights::KIND_STAFF), ...Rights::ADMIN_ONLY])->withTwoFactor()->create();
        $leaks = [];
        foreach ($this->answers($everything, $ids) as $uri => [$keys]) {
            array_push($leaks, ...$this->costOrMargin($uri, $keys));
        }

        $this->assertSame([], $leaks);
        foreach (['/api/purchasing/orders', "/api/purchasing/orders/{$ids['purchaseOrder']}", "/api/workorders/{$ids['workOrder']}/costing", '/api/articles/price-overview'] as $uri) {
            $this->actingAs($everything)->getJson($uri)->assertForbidden();
            $this->actingAs($this->admin)->getJson($uri)->assertOk();
        }
    }

    /** The starting role of an installer: the price of an article, never what a job or an hour costs the customer. */
    public function test_an_installer_sees_article_prices_but_no_job_amounts_or_hourly_rate(): void
    {
        $ids = $this->records();
        $installer = User::factory()->withRole('installateur')->create();
        $allowed = ['sale_price_cents', 'business_price_cents', 'group_price_cents', 'price_tiers', 'article_price_cents', 'article_amount_cents'];
        $leaks = [];
        foreach ($this->answers($installer, $ids, 40) as $uri => [$keys]) {
            array_push($leaks, ...$this->costOrMargin($uri, $keys));
            // The article screens show what an article costs; everywhere else an amount is one of a job.
            if (! str_starts_with($uri, 'api/articles')) {
                foreach (array_filter($keys, static fn (string $key): bool => preg_match('/_cents$|hourly/', $key) === 1 && ! in_array($key, $allowed, true)) as $key) {
                    $leaks[] = $uri.': '.$key;
                }
            }
        }

        $this->assertSame([], $leaks);
        $this->actingAs($installer)->getJson("/api/workorders/{$ids['workOrder']}")->assertOk();
        $this->assertContains('sale_price_cents', self::keys($this->getJson("/api/articles/{$ids['article']}")->assertOk()->json()));
        $this->getJson('/api/quotes')->assertForbidden();
    }

    public function test_the_same_article_differs_per_right(): void
    {
        $article = $this->records()['article'];
        $hidden = ['cost_price_cents', 'transport_cost_cents', 'price_factor'];

        $seen = $this->actingAs($this->viewer)->getJson("/api/articles/$article")->assertOk();
        $full = $this->actingAs($this->admin)->getJson("/api/articles/$article")->assertOk();

        foreach ([...$hidden, 'margin_pct', 'margin_cents', 'proposal'] as $key) {
            $this->assertContains($key, self::keys($full->json()));
            $this->assertNotContains($key, self::keys($seen->json()));
        }
        $this->assertNotContains('sale_price_cents', self::keys($seen->json()));

        // The sales price of an article is a choice of its own.
        $sales = $this->actingAs(User::factory()->withRights('artikelen.inzien', 'gegevens.artikelprijzen')->create())->getJson("/api/articles/$article")->assertOk();
        $this->assertContains('sale_price_cents', self::keys($sales->json()));
        $this->assertSame([], array_intersect([...$hidden, 'margin_pct', 'margin_cents', 'proposal'], self::keys($sales->json())));
    }

    public function test_sale_amounts_and_contact_details_follow_their_own_right(): void
    {
        $ids = $this->records();
        DB::table('quotes')->update(['owner_id' => $this->viewer->id]);
        foreach (["/api/webshop/orders/{$ids['order']}", '/api/webshop/orders', '/api/customers', "/api/customers/{$ids['customer']}", '/api/quotes', "/api/quotes/{$ids['quote']}", "/api/workorders/{$ids['workOrder']}"] as $uri) {
            $keys = self::keys($this->actingAs($this->viewer)->getJson($uri)->assertOk()->json());
            $this->assertSame([], preg_grep('/_cents$|^email$|phone$/', $keys), $uri);
        }

        $contact = User::factory()->withRights('klanten.inzien', 'gegevens.klantcontact')->create();
        $keys = self::keys($this->actingAs($contact)->getJson("/api/customers/{$ids['customer']}")->assertOk()->json());
        $this->assertContains('email', $keys);
        $this->assertNotContains('total_cents', $keys);
    }

    public function test_exports_leave_the_columns_out(): void
    {
        $this->records();
        foreach (['/api/stock/export' => ['Waarde'], '/api/stock/count-sheet' => ['Inkoopprijs'], '/api/stock/book-sheet' => ['Inkoopprijs', 'Transportkosten per eenheid', 'Kostprijs (alleen info)', 'Waarde (alleen info)'], '/api/webshop/orders.xlsx' => ['Totaal incl. btw', 'E-mail', 'Telefoon']] as $uri => $columns) {
            $full = $this->header($this->admin, $uri);
            $seen = $this->header($this->viewer, $uri);
            foreach ($columns as $column) {
                $this->assertContains($column, $full, $uri);
                $this->assertNotContains($column, $seen, $uri);
            }
        }
    }

    public function test_costing_is_only_for_the_administrator(): void
    {
        $workOrder = $this->records()['workOrder'];
        foreach (["/api/workorders/$workOrder/costing", "/api/workorders/$workOrder/costing.xlsx"] as $uri) {
            $this->actingAs(User::factory()->staff()->create())->getJson($uri)->assertForbidden();
            $this->actingAs($this->admin)->getJson($uri)->assertOk();
        }
    }

    public function test_the_transport_order_of_a_sales_shipment_is_only_for_the_administrator(): void
    {
        $shipment = $this->records()['shipment'];
        DB::table('sales_shipments')->where('id', $shipment)->update(['contact_name' => 'Contact', 'contact_phone' => '0612345678']);
        $order = TransportOrder::query()->create(['number' => 'TO-1', 'sales_shipment_id' => $shipment, 'supplier_id' => self::first('suppliers'), 'kind' => TransportOrder::KIND_QUOTE, 'status' => TransportOrder::QUOTE_RECEIVED, 'amount_cents' => 12345]);

        $this->actingAs(User::factory()->staff()->create());
        $this->postJson("/api/webshop/transport-orders/{$order->id}/convert", ['send' => false])->assertForbidden();
        $this->getJson("/api/purchasing/transport-orders/{$order->id}/pdf")->assertForbidden();

        $this->actingAs($this->admin)->postJson("/api/webshop/transport-orders/{$order->id}/convert", ['send' => false])->assertOk();
        $full = PdfText::of((string) $this->get("/api/purchasing/transport-orders/{$order->id}/pdf")->assertOk()->getContent());
        $this->assertStringContainsString('0612345678', $full);
        $this->assertStringContainsString('Afgesproken prijs', $full);
    }

    public function test_a_picker_does_not_reach_a_sales_shipment(): void
    {
        $shipment = $this->records()['shipment'];
        $this->actingAs(User::factory()->withRights('magazijn.volledig')->create())->getJson("/api/webshop/sales-shipments/$shipment")->assertForbidden();
    }

    public function test_customer_searches_do_not_confirm_a_hidden_email_address(): void
    {
        $order = DB::table('web_orders')->where('email', '<>', '')->first(['id', 'email']);
        $customer = DB::table('customers')->where('email', '<>', '')->first(['id', 'email']);
        $this->assertNotNull($order);
        $this->assertNotNull($customer);
        assert(is_string($order->email) && is_string($customer->email));
        foreach ([['/api/customers?q=', $customer->email], ['/api/quotes/customers?q=', $customer->email], ['/api/webshop/orders?q=', $order->email]] as [$uri, $email]) {
            $this->assertNotSame([], $this->actingAs($this->admin)->getJson($uri.urlencode($email))->assertOk()->json('data'), $uri);
            $this->assertSame([], $this->actingAs($this->viewer)->getJson($uri.urlencode($email))->assertOk()->json('data'), $uri);
        }
    }

    public function test_sign_ups_leave_the_email_address_out(): void
    {
        DB::table('customers')->where('id', self::first('customers'))->update(['business_requested_at' => now(), 'price_group_id' => null]);
        $this->assertContains('email', self::keys($this->actingAs($this->admin)->getJson('/api/price-agreements/sign-ups')->assertOk()->json()));
        $this->assertNotContains('email', self::keys($this->actingAs($this->viewer)->getJson('/api/price-agreements/sign-ups')->assertOk()->json()));
    }

    public function test_only_an_administrator_changes_the_mail_account(): void
    {
        $clerk = User::factory()->withRights('instellingen.volledig')->withTwoFactor()->create();
        $this->actingAs($clerk)->putJson('/api/admin/settings', ['mailSender' => 'info@example.test'])->assertUnprocessable()->assertJsonValidationErrors('mailSender');
        $this->actingAs($clerk)->postJson('/api/admin/mail/graph-setup', ['sender' => 'info@example.test'])->assertForbidden();
        $this->actingAs($this->admin)->putJson('/api/admin/settings', ['mailSender' => 'info@example.test'])->assertOk();
    }

    public function test_the_search_box_neither_shows_nor_confirms_contact_details(): void
    {
        $customer = DB::table('customers')->where('email', '<>', '')->first(['id', 'name', 'email']);
        $this->assertNotNull($customer);
        $email = $customer->email;
        $this->assertIsString($email);
        $name = $customer->name;
        $this->assertIsString($name);

        $this->actingAs($this->admin)->getJson('/api/search?q='.urlencode($email))->assertOk()->assertJsonFragment(['id' => $customer->id]);
        $this->actingAs($this->viewer)->getJson('/api/search?q='.urlencode($email))->assertOk()->assertJsonMissing(['id' => $customer->id]);
        $found = $this->actingAs($this->viewer)->getJson('/api/search?q='.urlencode($name))->assertOk()->assertJsonFragment(['id' => $customer->id]);
        $this->assertStringNotContainsString($email, (string) $found->getContent());
    }

    public function test_saving_without_seeing_the_prices_keeps_them(): void
    {
        $this->records();
        // A loose article: the cost price of a composed one always comes from its parts (Melding: TAK-0373).
        $article = DB::table('articles')->where('code', 'TEST-SPR-10')->value('id');
        $this->assertIsString($article);
        DB::table('articles')->where('id', $article)->update(['cost_price_cents' => 1234]);
        $body = (array) $this->actingAs($this->admin)->getJson("/api/articles/$article")->assertOk()->json();
        $editor = User::factory()->withRights('artikelen.bewerken')->create();

        $this->actingAs($editor)->putJson("/api/articles/$article", ['cost_price_cents' => 1, 'sale_price_cents' => 1, 'name' => 'Nieuwe naam', 'unit' => 'st'] + array_diff_key($body, ['id' => 1]))->assertOk();

        $this->assertDatabaseHas('articles', ['id' => $article, 'name' => 'Nieuwe naam', 'cost_price_cents' => 1234]);
        $this->assertDatabaseMissing('articles', ['id' => $article, 'sale_price_cents' => 1]);
    }

    public function test_quote_settings_keep_the_amounts_someone_does_not_see(): void
    {
        $settings = (array) $this->getJson('/api/quotes/settings')->assertOk()->json();
        $this->putJson('/api/quotes/settings', ['hourly_cost_cents' => 4100, 'min_margin_bp' => 1500, 'markup_bp' => 700, 'hourly_rate_cents' => 6100, 'helpers' => [['name' => 'Hulp', 'cost_rate_cents' => 2000, 'tempo_pct' => 50]]] + $settings)->assertOk();
        $clerk = User::factory()->withRights('instellingen.bewerken', 'offertes.inzien')->withTwoFactor()->create();
        $this->actingAs($clerk);

        $seen = (array) $this->getJson('/api/quotes/settings')->assertOk()->json();
        $this->assertSame([], array_intersect(['hourly_cost_cents', 'min_margin_bp', 'markup_bp', 'hourly_rate_cents'], array_keys($seen)));
        $this->putJson('/api/quotes/settings', ['valid_days' => 45, 'hourly_cost_cents' => 1, 'helpers' => [['name' => 'x', 'cost_rate_cents' => 0, 'tempo_pct' => 0]]] + $seen)->assertOk()->assertJsonMissingPath('hourly_cost_cents');

        $this->actingAs($this->admin)->getJson('/api/quotes/settings')->assertOk()->assertJson(['valid_days' => 45, 'hourly_cost_cents' => 4100, 'min_margin_bp' => 1500, 'markup_bp' => 700, 'hourly_rate_cents' => 6100, 'helpers' => [['name' => 'Hulp', 'cost_rate_cents' => 2000]]]);
    }

    /**
     * One record per route parameter, made by the administrator where the test data has none.
     *
     * @return array<string, string>
     */
    private function records(): array
    {
        $this->actingAs($this->admin);
        $article = self::first('articles');
        // By number: the first row without an order can be any order, also the cancelled TEST-W-0008.
        $order = DB::table('web_orders')->where('number', 'TEST-W-0001')->value('id');
        $this->assertIsString($order);
        $openOrder = DB::table('web_orders')->where('number', 'TEST-W-0002')->value('id');
        $this->assertIsString($openOrder);
        $location = $this->getJson('/api/locations')->assertOk()->json('items.0.key');
        $this->assertIsString($location);
        $category = new Category;
        $category->forceFill(['name' => 'Sproeiers', 'level' => 1])->save();
        $debtor = new Debtor;
        $debtor->forceFill(['number' => 1000, 'name' => 'Debiteur', 'customer_id' => self::first('customers')])->save();
        $supplier = $this->made('/api/suppliers', ['name' => 'Leverancier', 'order_email' => 'inkoop@example.test', 'country' => 'NL', 'currency' => 'EUR', 'contacts' => [], 'default_discount_pct' => 5, 'price_factor' => 2]);

        $shipment = $this->made('/api/webshop/sales-shipments', ['web_order_id' => $order]);
        $transport = TransportOrder::query()->create(['number' => 'TO-WALK', 'sales_shipment_id' => $shipment, 'supplier_id' => $supplier, 'kind' => TransportOrder::KIND_QUOTE, 'status' => TransportOrder::QUOTE_RECEIVED, 'amount_cents' => 12345]);
        $request = new ServiceRequest;
        $request->forceFill(['number' => 'M-1', 'customer_id' => self::first('customers'), 'kind' => 'storing', 'subject' => 'Lek', 'description' => 'De pomp lekt.', 'phone' => '0612345678'])->save();
        $inquiry = app(Inquiries::class)->receive(Inquiry::SHOP, ['kind' => 'advies', 'name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => '0612345678', 'reference' => null, 'message' => 'Hoeveel sproeiers?']);
        $page = new Page;
        $page->forceFill(['name' => 'about', 'title' => 'Over ons'])->save();
        $purchaseOrder = $this->made('/api/purchasing/orders', ['supplier_id' => $supplier, 'lines' => [['article_id' => $article, 'quantity' => '5', 'unit_cost_cents' => 500]]]);
        DB::table('purchase_orders')->where('id', $purchaseOrder)->update(['status' => PurchaseOrder::ORDERED]);

        return [
            'article' => $article, 'order' => $order, 'supplier' => $supplier, 'openOrder' => $openOrder, 'key' => $location, 'category' => $category->id, 'debtor' => $debtor->id,
            'transportOrder' => $transport->id, 'request' => $request->id, 'inquiry' => $inquiry->id,
            'draft' => $this->made('/api/webshop/order-drafts', ['source' => 'telefoon', 'customer_id' => self::first('customers'), 'title' => 'Concept', 'data' => ['lines' => [['code' => 'A', 'qty' => 1]]]]),
            'plan' => $this->made('/api/plans', ['data' => ['meta' => ['name' => 'Tuin', 'customer' => 'Jan', 'address' => 'Dorpsstraat 1'], 'areas' => [], 'elements' => [], 'sprinklers' => [], 'zones' => []]]),
            'customer' => self::first('customers'), 'quote' => self::first('quotes'), 'workOrder' => self::first('work_orders'), 'return' => self::first('web_returns'),
            'invoice' => self::first('invoices'),
            'purchaseOrder' => $purchaseOrder,
            'count' => $this->made('/api/stock-counts', ['kind' => 'tussentijds', 'name' => 'Telling', 'reference_date' => now()->toDateString(), 'scope' => 'alles']),
            'shipment' => $shipment,
            'kind' => 'paginas', 'item' => $page->id, 'page' => $page->id,
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function made(string $uri, array $body): string
    {
        $id = $this->postJson($uri, $body)->assertCreated()->json('id');
        $this->assertIsString($id);

        return $id;
    }

    private static function first(string $table): string
    {
        // The oldest row (the ids follow the time): without an order PostgreSQL may give any row, such as a cancelled order.
        $id = DB::table($table)->orderBy('id')->value('id');
        self::assertIsString($id, "No test data in $table");

        return $id;
    }

    /**
     * @return list<string>
     */
    private function header(User $user, string $uri): array
    {
        $bytes = (string) $this->actingAs($user)->get($uri)->assertOk()->getContent();

        return WorkbookText::texts($bytes);
    }

    /**
     * Every GET address that answers this user, with the field names (JSON), or the texts (a file), and the whole text.
     *
     * @param  array<string, string>  $ids
     * @param  int  $least  so many answers must hold data; without records the walk would always pass
     * @return array<string, array{list<string>, string}>
     */
    private function answers(User $user, array $ids, int $least = 80): array
    {
        $answers = [];
        $unread = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! str_starts_with($route->uri(), 'api/')) {
                continue;
            }
            $query = self::QUERY[$route->uri()] ?? '';
            $uri = (string) preg_replace_callback('/\{(\w+)\}/', static fn (array $match): string => self::recordFor($route->uri(), $match[1], $ids), $route->uri().($query === '' ? '' : '?'.$query));
            $response = $this->actingAs($user)->getJson('/'.$uri);
            $type = (string) $response->headers->get('Content-Type');
            if ($response->isOk() && $response->baseResponse instanceof JsonResponse) {
                $answers[$route->uri()] = [self::keys($response->json()), (string) $response->getContent()];
            } elseif ($response->isOk() && str_contains($type, 'spreadsheetml')) {
                $texts = array_merge(...array_map(static fn (int $sheet): array => WorkbookText::texts((string) $response->getContent(), $sheet), range(1, 9)));
                $answers[$route->uri()] = [array_values(array_filter($texts, static fn (string $text): bool => preg_match(self::COST_COLUMN, $text) === 1)), implode("\n", $texts)];
            } elseif ($response->isOk() && str_contains($type, 'pdf')) {
                $answers[$route->uri()] = [[], PdfText::of((string) $response->getContent())];
            } elseif ($response->getStatusCode() !== 403 && ! in_array($route->uri(), self::UNREAD, true)) {
                $unread[] = $route->uri().': '.$response->getStatusCode();
            }
        }
        $this->assertSame([], array_values(array_diff(self::UNREAD, array_map(static fn (LaravelRoute $route): string => $route->uri(), Route::getRoutes()->getRoutes()))), 'These addresses are gone: remove them from UNREAD.');
        $this->assertSame([], $unread, 'The walk does not see what these addresses give: see UNREAD.');
        $this->assertGreaterThan($least, count(array_filter($answers, static fn (array $answer): bool => $answer[0] !== [])));

        return $answers;
    }

    /**
     * The record that fits a parameter of an address: some names mean something else in another part of the app.
     *
     * @param  array<string, string>  $ids
     */
    private static function recordFor(string $uri, string $name, array $ids): string
    {
        return $ids[match (true) {
            $name === 'order' && preg_match('/purchasing|receipts/', $uri) === 1 => 'purchaseOrder',
            $name === 'order' && str_contains($uri, 'orderpick') => 'openOrder',
            $name === 'subject' => str_contains($uri, 'categories') ? 'category' : 'article',
            $name === 'id' && str_contains($uri, 'service-requests') => 'request',
            default => $name,
        }] ?? '-';
    }

    /**
     * @param  list<string>  $keys
     * @return list<string>
     */
    private function costOrMargin(string $uri, array $keys): array
    {
        $found = array_filter($keys, static fn (string $key): bool => (preg_match(self::COST_OR_MARGIN, $key) === 1 || preg_match(self::COST_COLUMN, $key) === 1) && ! in_array($key, self::HARMLESS, true));

        return array_values(array_map(static fn (string $key): string => $uri.': '.$key, $found));
    }

    /**
     * All field names in an answer, at any depth.
     *
     * @return list<string>
     */
    private static function keys(mixed $data): array
    {
        $keys = [];
        foreach (is_array($data) ? $data : [] as $key => $value) {
            array_push($keys, ...(is_string($key) ? [$key] : []), ...self::keys($value));
        }

        return array_values(array_unique($keys));
    }
}
