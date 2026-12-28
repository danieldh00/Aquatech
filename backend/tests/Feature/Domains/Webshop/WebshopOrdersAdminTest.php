<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Http\Orders\ExportOrdersController;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\Orders\NoOrderStock;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\StockAvailability;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\WebshopOn;
use Tests\Support\ShopCustomerSession;
use Tests\TestCase;

/**
 * Webshop orders in the app (ADR 0046): list, detail and cancel, only with `beheer`.
 */
final class WebshopOrdersAdminTest extends TestCase
{
    use RefreshDatabase, WebshopOn, WebshopTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        // Orders are about pricing and status here; stock levels have their own tests (domain Stock).
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        $this->app->instance(OrderStock::class, new NoOrderStock);
    }

    private function placeOrder(string $name = 'Jan Tuin'): string
    {
        $customer = $this->customer();
        $id = $this->postJson('/api/shop/orders', [
            'customer_id' => $customer->id,
            'name' => $name,
            'email' => 'jan@example.nl',
            'address' => ['name' => $name, 'street' => 'Dorpsstraat', 'house_number' => '1', 'postcode' => '8071AA', 'city' => 'Nunspeet', 'country' => 'NL'],
            'form_ms' => 5000, 'shipping_method' => 'dpd',
            'shipping_excl_cents' => 0,
            'payment_method' => 'rekening',
            'lines' => [['code' => 'SPR-1', 'qty' => 1]],
        ], ShopCustomerSession::headers($this->shopHeaders(), $customer->id))->assertCreated()->json('order.id');
        $this->assertIsString($id);

        return $id;
    }

    public function test_orders_need_beheer(): void
    {
        $this->getJson('/api/webshop/orders')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/orders')->assertForbidden();
        $this->postJson('/api/webshop/orders/00000000-0000-4000-8000-000000000000/cancel')->assertForbidden();
    }

    public function test_list_searches_and_filters(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $first = $this->placeOrder('Jan Tuin');
        $second = $this->placeOrder('Piet Gras');
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/webshop/orders')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('data.0.name', 'Piet Gras');
        $this->getJson('/api/webshop/orders?q=PIET')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $second);
        $this->getJson('/api/webshop/orders?q=-0001')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $first);
        $this->getJson('/api/webshop/orders?source=webshop')->assertOk()->assertJsonPath('total', 2)->assertJsonPath('data.0.source', 'webshop');
        $this->getJson('/api/webshop/orders?source=balie')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/webshop/orders?status=geannuleerd')->assertOk()->assertJsonPath('total', 0);
        // The counts are over all orders, whatever the filter.
        $this->getJson('/api/webshop/orders?q=PIET')->assertOk()->assertJsonPath('counts', ['nieuw' => 2, 'werkorder' => 0, 'verzonden' => 0, 'geannuleerd' => 0]);
        $this->getJson('/api/webshop/orders?status=weg&per_page=500')->assertUnprocessable()->assertJsonValidationErrors(['status', 'per_page']);
        $this->getJson('/api/webshop/orders?source=post')->assertUnprocessable()->assertJsonValidationErrors(['source']);

        $this->getJson('/api/webshop/orders/'.$first)->assertOk()
            ->assertJsonPath('order.lines.0.code', 'SPR-1')
            ->assertJsonPath('payments', [])
            ->assertJsonMissingPath('order.guest_token_hash');
    }

    public function test_cancel_only_a_new_unpaid_order(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $open = $this->placeOrder();
        $paid = $this->placeOrder();
        DB::table('web_orders')->where('id', $paid)->update(['payment_method' => 'online', 'pay_status' => 'betaald']);
        $this->actingAs(User::factory()->admin()->create());

        $this->postJson('/api/webshop/orders/'.$open.'/cancel')->assertOk()->assertJsonPath('order.status', 'geannuleerd');
        $this->postJson('/api/webshop/orders/'.$open.'/cancel')->assertConflict()->assertJsonPath('code', 'not_cancellable');
        $this->postJson('/api/webshop/orders/'.$paid.'/cancel')->assertConflict()->assertJsonPath('code', 'paid_needs_refund');
        $this->assertSame(WebOrder::NEW, WebOrder::query()->whereKey($paid)->value('status'));
        $this->assertSame(1, DB::table('audit_log')->where('event', 'webshop.order_cancelled')->count());
    }

    public function test_order_of_another_tenant_is_not_found(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $id = $this->placeOrder();
        DB::table('web_orders')->where('id', $id)->update(['tenant_id' => Tenant::query()->create(['name' => 'Andere organisatie'])->id]);
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/webshop/orders/'.$id)->assertNotFound();
        $this->postJson('/api/webshop/orders/'.$id.'/cancel')->assertNotFound();
        $this->getJson('/api/webshop/orders')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_export_is_excel_with_the_filter_and_needs_beheer(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $this->placeOrder('Jan Tuin');
        $this->placeOrder('Piet Gras');
        $this->getJson('/api/webshop/orders.xlsx')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/orders.xlsx')->assertForbidden();

        $this->actingAs(User::factory()->admin()->create());
        $response = $this->get('/api/webshop/orders.xlsx?q=piet')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $response->headers->get('Content-Type'));
        $table = (new XlsxReader)->read((string) $response->getContent());
        $this->assertSame(ExportOrdersController::ORDER_HEADER, $table['headers']);
        $this->assertCount(1, $table['rows']);
        $this->assertSame('Piet Gras', $table['rows'][0]['cells'][3]);
    }

    public function test_export_says_when_there_are_more_orders_than_fit(): void
    {
        $this->shopArticle('SPR-1', 1000);
        $id = $this->placeOrder();
        $columns = array_values(array_diff(Schema::getColumnListing('web_orders'), ['id', 'number', 'created_at']));
        $list = implode(', ', array_map(static fn (string $column): string => '"'.$column.'"', $columns));
        DB::statement("INSERT INTO web_orders (id, number, created_at, {$list}) SELECT gen_random_uuid(), 'OUD-' || copy, created_at - interval '1 day', {$list} FROM web_orders, generate_series(1, ?) AS copy WHERE id = ?", [ExportOrdersController::LIMIT, $id]);
        $this->actingAs(User::factory()->admin()->create());

        $rows = (new XlsxReader)->read((string) $this->get('/api/webshop/orders.xlsx')->assertOk()->getContent(), 6000)['rows'];

        $this->assertCount(ExportOrdersController::LIMIT + 1, $rows);
        $this->assertStringStartsWith('Let op: alleen de nieuwste 5000 bestellingen', $rows[ExportOrdersController::LIMIT]['cells'][0]);
    }
}
