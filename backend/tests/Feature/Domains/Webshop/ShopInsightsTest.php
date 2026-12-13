<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Webshop\Orders\WebOrderPaid;
use App\Domains\Webshop\Orders\WebOrderPlaced;
use App\Models\User;
use App\Support\Spreadsheet\XlsxReader;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Search terms without a result and the purchase funnel of the shop: only counters, nothing about the visitor; the shop
 * reports what only it sees, the API counts orders and payments itself; reading needs `beheer`.
 */
final class ShopInsightsTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    public function test_search_misses_are_counted_per_normalised_term_and_listed_for_beheer(): void
    {
        $headers = $this->shopHeaders();
        $this->postJson('/api/shop/search-misses', ['term' => 'Sproeier  Ø20'], $headers)->assertNoContent();
        $this->postJson('/api/shop/search-misses', ['term' => 'sproeier o20'], $headers)->assertNoContent();
        // Personal data and short terms are skipped without an error.
        $this->postJson('/api/shop/search-misses', ['term' => 'jan@example.nl'], $headers)->assertNoContent();
        $this->postJson('/api/shop/search-misses', ['term' => '0612345678'], $headers)->assertNoContent();
        $this->postJson('/api/shop/search-misses', ['term' => 'x'], $headers)->assertNoContent();
        $this->postJson('/api/shop/search-misses', [], $headers)->assertUnprocessable();
        $this->postJson('/api/shop/search-misses', ['term' => 'sproeier'])->assertUnauthorized();

        $this->getJson('/api/webshop/search-misses')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/search-misses')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $items = $this->getJson('/api/webshop/search-misses')->assertOk()->json('items');
        $this->assertCount(1, $items);
        $this->assertSame('sproeier o20', $items[0]['term']);
        $this->assertSame(2, $items[0]['hits']);

        $file = $this->get('/api/webshop/search-misses.xlsx')->assertOk();
        $table = (new XlsxReader)->read($file->getContent());
        $this->assertSame(['Zoekterm', 'Keer gezocht', 'Eerste keer', 'Laatste keer'], $table['headers']);
    }

    public function test_funnel_counts_shop_steps_orders_and_payments_and_reports_the_share_of_the_previous_step(): void
    {
        $headers = $this->shopHeaders();
        foreach (['product', 'product', 'product', 'product', 'cart_add', 'cart_add', 'checkout_login'] as $step) {
            $this->postJson('/api/shop/events', ['step' => $step], $headers)->assertNoContent();
        }
        // The API counts these itself, so the shop may not report them.
        $this->postJson('/api/shop/events', ['step' => 'order'], $headers)->assertUnprocessable();
        $this->postJson('/api/shop/events', ['step' => 'nonsense'], $headers)->assertUnprocessable();
        WebOrderPlaced::dispatch('00000000-0000-7000-8000-000000000001');
        WebOrderPaid::dispatch('00000000-0000-7000-8000-000000000001');

        $this->getJson('/api/webshop/funnel')->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->getJson('/api/webshop/funnel')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/webshop/funnel?days=0')->assertUnprocessable();

        $report = $this->getJson('/api/webshop/funnel?days=7')->assertOk()->json();
        $counts = array_column($report['steps'], 'count', 'key');
        $this->assertSame(['product' => 4, 'cart_add' => 2, 'cart' => 0, 'checkout' => 0, 'order' => 1, 'paid' => 1], $counts);
        $this->assertSame(50.0, $report['steps'][1]['of_previous']);
        $this->assertNull($report['steps'][3]['of_previous']);
        $this->assertSame(1, array_column($report['extra'], 'count', 'key')['checkout_login']);
        $this->assertCount(1, $report['per_day']);
        $this->assertSame(4, $report['per_day'][0]['product']);

        $file = $this->get('/api/webshop/funnel.xlsx?days=7')->assertOk();
        $table = (new XlsxReader)->read($file->getContent());
        $this->assertSame(['Stap', 'Aantal', 'Ten opzichte van de vorige stap (%)'], $table['headers']);
    }

    public function test_the_counters_of_another_organisation_stay_invisible(): void
    {
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('shop_search_misses')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $other->id, 'term' => 'vreemd', 'hits' => 5, 'first_at' => now(), 'last_at' => now()]);
        DB::table('shop_funnel_days')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $other->id, 'day' => now()->format('Y-m-d'), 'step' => 'product', 'hits' => 9]);
        $this->actingAs(User::factory()->admin()->create());

        $this->assertSame([], $this->getJson('/api/webshop/search-misses')->assertOk()->json('items'));
        $this->assertSame(0, $this->getJson('/api/webshop/funnel')->assertOk()->json('steps.0.count'));
    }
}
