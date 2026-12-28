<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\WebshopOn;
use Tests\TestCase;

/**
 * Sales orders entered by hand (TAK-0040): the price preview with the customer's price, an own price and a free line,
 * confirming into the number series VO, the details only staff see, and the concepts.
 */
final class ManualOrdersTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function entry(string $customerId, array $extra = []): array
    {
        return [
            'customer_id' => $customerId,
            'shipping_method' => 'ophalen',
            'lines' => [['code' => 'KOP-25', 'qty' => 2], ['name' => 'Snijwerk', 'qty' => 1, 'unit_excl_cents' => 6500, 'vat_rate' => 21]],
            ...$extra,
        ];
    }

    private function customerCard(): string
    {
        return $this->customer('particulier', ['name' => 'Jan Tuin', 'email' => 'jan@example.nl', 'phone' => '0612345678', 'address' => "Dorpsstraat 1\n8071AA Nunspeet"])->id;
    }

    public function test_routes_need_beheer(): void
    {
        $id = Str::uuid()->toString();
        foreach (['/api/webshop/order-entry/customers', '/api/webshop/order-entry/articles', '/api/webshop/order-drafts'] as $path) {
            $this->getJson($path)->assertUnauthorized();
        }
        $this->postJson('/api/webshop/order-entry/price', [])->assertUnauthorized();
        $this->postJson('/api/webshop/manual-orders', [])->assertUnauthorized();
        $this->deleteJson('/api/webshop/order-drafts/'.$id)->assertUnauthorized();

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/order-entry/customers')->assertForbidden();
        $this->postJson('/api/webshop/order-entry/price', [])->assertForbidden();
        $this->postJson('/api/webshop/manual-orders', [])->assertForbidden();
        $this->getJson('/api/webshop/order-drafts')->assertForbidden();
        $this->deleteJson('/api/webshop/order-drafts/'.$id)->assertForbidden();
    }

    public function test_price_uses_the_customer_price_marks_an_own_price_and_adds_up(): void
    {
        $this->shopArticle('KOP-25', 400);
        $customer = $this->customerCard();
        $this->actingAs(User::factory()->admin()->create());

        $plain = $this->postJson('/api/webshop/order-entry/price', $this->entry($customer))->assertOk();
        $plain->assertJsonPath('lines.0.code', 'KOP-25')->assertJsonPath('lines.0.overridden', false)->assertJsonPath('lines.0.list_excl_cents', 400)
            ->assertJsonPath('lines.1.code', null)->assertJsonPath('lines.1.line_excl_cents', 6500);
        // A private customer: incl. VAT per unit 484, two pieces 968 incl.; the free line 6500 excl. = 7865 incl.
        $this->assertSame(968 + 7865, $plain->json('totals.incl_cents'));

        $own = $this->postJson('/api/webshop/order-entry/price', $this->entry($customer, ['lines' => [['code' => 'kop-25', 'qty' => 2, 'unit_excl_cents' => 300]]]))->assertOk();
        $own->assertJsonPath('lines.0.overridden', true)->assertJsonPath('lines.0.unit_excl_cents', 300)->assertJsonPath('lines.0.list_excl_cents', 400);
    }

    public function test_price_refuses_unknown_and_unpublished_articles_and_bad_input(): void
    {
        $this->shopArticle('KOP-25', 400);
        $this->shopArticle('VERBORGEN', 400, [], [], false);
        $customer = $this->customerCard();
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/webshop/order-entry/price', $this->entry($customer, ['lines' => [['code' => 'VERBORGEN', 'qty' => 1]]]))
            ->assertStatus(422)->assertJsonPath('code', 'unknown_article')->assertJsonPath('codes.0', 'VERBORGEN');
        $this->postJson('/api/webshop/order-entry/price', $this->entry(Str::uuid()->toString()))->assertNotFound()->assertJsonPath('code', 'customer_not_found');
        $this->postJson('/api/webshop/order-entry/price', $this->entry($customer, ['lines' => [['code' => 'KOP-25', 'qty' => 1], ['code' => 'kop-25', 'qty' => 1]]]))->assertUnprocessable();
        $this->postJson('/api/webshop/order-entry/price', $this->entry($customer, ['lines' => [['qty' => 1]]]))->assertUnprocessable();
        $this->postJson('/api/webshop/order-entry/price', $this->entry($customer, ['shipping_method' => 'fiets']))->assertUnprocessable();
    }

    public function test_confirm_makes_a_vo_order_with_the_entered_details(): void
    {
        Event::fake([WebOrderPlaced::class]);
        $this->shopArticle('KOP-25', 400);
        $customer = $this->customerCard();
        $this->actingAs(User::factory()->admin()->create());
        $draft = $this->idOf($this->postJson('/api/webshop/order-drafts', ['source' => 'whatsapp', 'customer_id' => $customer, 'data' => ['x' => 1]])->assertCreated());

        $year = now('Europe/Amsterdam')->year;
        $made = $this->postJson('/api/webshop/manual-orders', $this->entry($customer, [
            'source' => 'whatsapp', 'customer_reference' => 'PO-77', 'contact_person' => 'Piet', 'desired_on' => '2026-12-20',
            'internal_note' => 'Bellen voor 8 uur', 'source_message' => 'Hoi, kun je morgen 2x koppeling klaarleggen?', 'send_confirmation' => false, 'draft_id' => $draft,
        ]))->assertCreated();
        $made->assertJsonPath('number', 'VO-'.$year.'-0001');
        Event::assertDispatched(WebOrderPlaced::class);
        $this->assertDatabaseMissing('order_drafts', ['id' => $draft]);

        $id = $this->idOf($made);
        $this->getJson('/api/webshop/orders/'.$id)->assertOk()
            ->assertJsonPath('order.source', 'whatsapp')->assertJsonPath('order.payment_method', 'rekening')->assertJsonPath('order.name', 'Jan Tuin')
            ->assertJsonPath('order.address.street', 'Dorpsstraat')->assertJsonPath('order.address.postcode', '8071AA')->assertJsonPath('order.lines.0.qty', 2)
            ->assertJsonPath('entry.customer_reference', 'PO-77')->assertJsonPath('entry.desired_on', '2026-12-20')->assertJsonPath('entry.source_message', 'Hoi, kun je morgen 2x koppeling klaarleggen?');
        // The order list shows it with its source, and a second order takes the next number.
        $this->getJson('/api/webshop/orders?source=whatsapp')->assertOk()->assertJsonPath('total', 1);
        $this->postJson('/api/webshop/manual-orders', $this->entry($customer, ['source' => 'balie', 'send_confirmation' => false]))->assertCreated()->assertJsonPath('number', 'VO-'.$year.'-0002');
    }

    public function test_confirm_checks_the_address_pickup_cost_and_source(): void
    {
        $this->shopArticle('KOP-25', 400);
        $withoutAddress = $this->customer('particulier', ['name' => 'Zonder adres', 'email' => 'a@example.nl'])->id;
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/webshop/manual-orders', $this->entry($withoutAddress, ['source' => 'email']))->assertStatus(422)->assertJsonPath('code', 'address_missing');
        $this->postJson('/api/webshop/manual-orders', $this->entry($withoutAddress, ['source' => 'email', 'address' => ['street' => 'Dorpsstraat', 'house_number' => '2', 'postcode' => '8071aa', 'city' => 'Nunspeet']]))
            ->assertCreated();
        $customer = $this->customerCard();
        $this->postJson('/api/webshop/manual-orders', $this->entry($customer, ['source' => 'email', 'shipping_excl_cents' => 500]))->assertStatus(422)->assertJsonPath('code', 'pickup_has_shipping_cost');
        $this->postJson('/api/webshop/manual-orders', $this->entry($customer, ['source' => 'webshop']))->assertUnprocessable();
        $this->postJson('/api/webshop/manual-orders', $this->entry($customer))->assertUnprocessable();
        $this->assertSame(1, DB::table('web_orders')->count());
    }

    public function test_the_shop_never_sees_the_staff_details(): void
    {
        $this->shopArticle('KOP-25', 400);
        $customer = $this->customerCard();
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->idOf($this->postJson('/api/webshop/manual-orders', $this->entry($customer, ['source' => 'telefoon', 'internal_note' => 'GEHEIM', 'send_confirmation' => false]))->assertCreated());

        // OrderData::full is what the shop shows the customer: it never carries the staff details.
        $order = OrderData::find($id);
        $this->assertNotNull($order);
        $this->assertStringNotContainsString('GEHEIM', (string) json_encode(OrderData::full($order, $order->lines)));
        $this->assertStringNotContainsString('internal_note', (string) json_encode(OrderData::full($order, $order->lines)));
    }

    public function test_confirming_twice_makes_one_order(): void
    {
        // Melding: TAK-0529: a retry after a lost answer, and two colleagues with the same concept open.
        $this->shopArticle('KOP-25', 400);
        $customer = $this->customerCard();
        $this->actingAs(User::factory()->admin()->create());
        $body = $this->entry($customer, ['source' => 'telefoon', 'send_confirmation' => false]);
        $key = ['Idempotency-Key' => (string) Str::uuid()];
        $first = $this->postJson('/api/webshop/manual-orders', $body, $key)->assertCreated();
        $this->postJson('/api/webshop/manual-orders', $body, $key)->assertCreated()->assertHeader('Idempotent-Replay', 'true')->assertJsonPath('id', $first->json('id'));
        $this->assertSame(1, DB::table('web_orders')->count());

        $draft = $this->idOf($this->postJson('/api/webshop/order-drafts', ['source' => 'telefoon', 'customer_id' => $customer, 'data' => ['x' => 1]])->assertCreated());
        $this->postJson('/api/webshop/manual-orders', [...$body, 'draft_id' => $draft], ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $this->postJson('/api/webshop/manual-orders', [...$body, 'draft_id' => $draft], ['Idempotency-Key' => (string) Str::uuid()])->assertConflict()->assertJsonPath('code', 'draft_gone');
        $this->assertSame(2, DB::table('web_orders')->count());
    }

    public function test_drafts_are_saved_listed_changed_and_discarded_in_the_own_organisation(): void
    {
        $customer = $this->customerCard();
        $this->actingAs(User::factory()->admin()->create());
        $draft = $this->idOf($this->postJson('/api/webshop/order-drafts', ['source' => 'telefoon', 'customer_id' => $customer, 'title' => 'Jan Tuin', 'data' => ['lines' => [['code' => 'A', 'qty' => 1]]]])->assertCreated());

        $this->getJson('/api/webshop/order-drafts')->assertOk()->assertJsonPath('data.0.id', $draft)->assertJsonPath('data.0.title', 'Jan Tuin');
        $this->getJson('/api/webshop/order-drafts/'.$draft)->assertOk()->assertJsonPath('data.lines.0.code', 'A');
        $this->putJson('/api/webshop/order-drafts/'.$draft, ['source' => 'email', 'customer_id' => Str::uuid()->toString(), 'data' => ['lines' => []]])->assertOk()->assertJsonPath('source', 'email')->assertJsonPath('customer_id', null);
        $this->postJson('/api/webshop/order-drafts', ['source' => 'shop', 'data' => []])->assertUnprocessable();
        $this->postJson('/api/webshop/order-drafts', ['source' => 'balie', 'data' => ['text' => str_repeat('x', 70000)]])->assertUnprocessable();

        DB::table('order_drafts')->where('id', $draft)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->getJson('/api/webshop/order-drafts/'.$draft)->assertNotFound();
        $this->putJson('/api/webshop/order-drafts/'.$draft, ['source' => 'email', 'data' => []])->assertNotFound();
        $this->deleteJson('/api/webshop/order-drafts/'.$draft)->assertNotFound();
        $this->getJson('/api/webshop/order-drafts')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_customer_and_article_search(): void
    {
        $article = $this->shopArticle('KOP-25', 400);
        $this->shopArticle('VERBORGEN', 400, [], [], false);
        $this->packaging($article, 'DOOS', 10);
        $this->customerCard();
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/webshop/order-entry/customers?q=tuin')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Jan Tuin')->assertJsonPath('data.0.address.street', 'Dorpsstraat')->assertJsonPath('data.0.address.house_number', '1');
        $articles = $this->getJson('/api/webshop/order-entry/articles?q=KOP')->assertOk();
        $articles->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', 'KOP-25')->assertJsonPath('data.0.packagings.0.code', 'KOP-25@DOOS');
    }

    /**
     * The id of a freshly made record from a response.
     *
     * @param  TestResponse<Response>  $response
     */
    private function idOf(TestResponse $response): string
    {
        $id = $response->json('id');
        $this->assertIsString($id);

        return $id;
    }
}
