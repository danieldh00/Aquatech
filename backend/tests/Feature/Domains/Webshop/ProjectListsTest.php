<?php

namespace Tests\Feature\Domains\Webshop;

use App\Domains\Klanten\Customer;
use App\Domains\Settings\Settings;
use App\Domains\Webshop\NoStockInformation;
use App\Domains\Webshop\StockAvailability;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Project lists of business customers (TAK-0044): save a cart under a name, read it with the current price, change,
 * copy and delete it; only for business customers and only the own lists.
 */
final class ProjectListsTest extends TestCase
{
    use RefreshDatabase, WebshopTestHelpers;

    private const string PASSWORD = 'Tuin-Plan-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(StockAvailability::class, new NoStockInformation);
        app(Settings::class)->set('modules', ['webshop' => true]);
        $this->shopArticle('SPR-1', 30000);
        $this->shopArticle('PIJP-32', 1000);
    }

    /**
     * Registers a shop account and returns the session headers.
     *
     * @return array<string, string>
     */
    private function account(string $email, string $group): array
    {
        $session = $this->postJson('/api/shop/account/register', [
            'form_ms' => 5000, 'name' => 'Jan Tuin', 'email' => $email, 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD,
        ], $this->shopHeaders())->assertCreated()->json('session');
        $this->assertIsString($session);
        Customer::query()->where('email', $email)->firstOrFail()->forceFill(['customer_group' => $group])->save();

        return $this->shopHeaders() + ['X-Shop-Session' => $session];
    }

    public function test_it_needs_a_session_and_a_business_customer(): void
    {
        $this->getJson('/api/shop/account/project-lists', $this->shopHeaders())->assertUnauthorized();
        $private = $this->account('part@example.nl', 'particulier');
        $this->getJson('/api/shop/account/project-lists', $private)->assertForbidden();
        $this->postJson('/api/shop/account/project-lists', ['name' => 'X', 'lines' => [['code' => 'SPR-1', 'qty' => 1]]], $private)->assertForbidden();
    }

    public function test_a_list_is_saved_read_back_with_current_prices_changed_copied_and_deleted(): void
    {
        $headers = $this->account('zakelijk@example.nl', 'zakelijk');
        $made = $this->postJson('/api/shop/account/project-lists', [
            'name' => 'Villa Bovweg 12', 'note' => 'Fase 1', 'lines' => [['code' => 'SPR-1', 'qty' => 2], ['code' => 'PIJP-32', 'qty' => 10], ['code' => 'SPR-1', 'qty' => 1]],
        ], $headers)->assertCreated()
            ->assertJsonPath('list.name', 'Villa Bovweg 12')->assertJsonPath('list.status', 'concept')
            ->assertJsonCount(2, 'list.lines')->assertJsonPath('list.lines.0.qty', 3)->assertJsonPath('list.lines.0.unit_excl_cents', 30000)
            ->assertJsonPath('list.total_excl_cents', 3 * 30000 + 10 * 1000);
        $id = $made->json('list.id');
        $this->assertIsString($id);

        // The price is the current one: change the article price and read again.
        DB::table('articles')->where('code', 'SPR-1')->update(['sale_price_cents' => 25000]);
        $this->getJson('/api/shop/account/project-lists/'.$id, $headers)->assertOk()->assertJsonPath('list.lines.0.unit_excl_cents', 25000);
        $this->getJson('/api/shop/account/project-lists', $headers)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.line_count', 2)->assertJsonPath('data.0.value_excl_cents', 3 * 25000 + 10 * 1000);

        $this->putJson('/api/shop/account/project-lists/'.$id, ['name' => 'Villa 12', 'lines' => [['code' => 'PIJP-32', 'qty' => 4]]], $headers)->assertOk()
            ->assertJsonPath('list.name', 'Villa 12')->assertJsonPath('list.note', 'Fase 1')->assertJsonCount(1, 'list.lines');
        $copy = $this->postJson('/api/shop/account/project-lists/'.$id.'/copy', [], $headers)->assertCreated()->assertJsonPath('list.name', 'Villa 12 (kopie)')->assertJsonCount(1, 'list.lines');
        $this->getJson('/api/shop/account/project-lists', $headers)->assertJsonCount(2, 'data');

        $copyId = $copy->json('list.id');
        $this->assertIsString($copyId);
        $this->deleteJson('/api/shop/account/project-lists/'.$copyId, [], $headers)->assertOk();
        $this->getJson('/api/shop/account/project-lists', $headers)->assertJsonCount(1, 'data');
        $this->assertSame(1, DB::table('shop_project_list_lines')->count());
    }

    public function test_an_article_that_is_gone_stays_on_the_list_as_not_available(): void
    {
        $headers = $this->account('zakelijk@example.nl', 'zakelijk');
        $id = $this->postJson('/api/shop/account/project-lists', ['name' => 'Oud', 'lines' => [['code' => 'SPR-1', 'qty' => 1], ['code' => 'BESTAAT-NIET', 'qty' => 2]]], $headers)->assertCreated()->json('list.id');
        $this->assertIsString($id);

        $this->getJson('/api/shop/account/project-lists/'.$id, $headers)->assertOk()
            ->assertJsonPath('list.lines.1.code', 'BESTAAT-NIET')->assertJsonPath('list.lines.1.available', false)->assertJsonPath('list.lines.1.unit_excl_cents', null)
            ->assertJsonPath('list.total_excl_cents', 30000);
    }

    public function test_codes_are_trimmed_and_upper_cased_so_they_match_the_pricer(): void
    {
        $headers = $this->account('zakelijk@example.nl', 'zakelijk');
        $id = $this->postJson('/api/shop/account/project-lists', ['name' => 'Klein', 'lines' => [['code' => ' spr-1 ', 'qty' => 1]]], $headers)->assertCreated()
            ->assertJsonPath('list.lines.0.code', 'SPR-1')->assertJsonPath('list.lines.0.available', true)->json('list.id');
        $this->assertIsString($id);
        $this->getJson('/api/shop/account/project-lists', $headers)->assertJsonPath('data.0.value_excl_cents', 30000);
    }

    public function test_another_customer_cannot_see_change_or_delete_a_list(): void
    {
        $mine = $this->account('a@example.nl', 'zakelijk');
        $other = $this->account('b@example.nl', 'zakelijk');
        $id = $this->postJson('/api/shop/account/project-lists', ['name' => 'Mijn', 'lines' => [['code' => 'SPR-1', 'qty' => 1]]], $mine)->assertCreated()->json('list.id');
        $this->assertIsString($id);

        $this->getJson('/api/shop/account/project-lists', $other)->assertJsonCount(0, 'data');
        $this->getJson('/api/shop/account/project-lists/'.$id, $other)->assertNotFound()->assertJsonPath('code', 'project_list_not_found');
        $this->putJson('/api/shop/account/project-lists/'.$id, ['name' => 'Gekaapt'], $other)->assertNotFound();
        $this->postJson('/api/shop/account/project-lists/'.$id.'/copy', [], $other)->assertNotFound();
        $this->deleteJson('/api/shop/account/project-lists/'.$id, [], $other)->assertNotFound();
        $this->assertSame('Mijn', DB::table('shop_project_lists')->where('id', $id)->value('name'));
    }

    public function test_a_name_and_lines_are_required_and_the_number_of_lists_is_limited(): void
    {
        $headers = $this->account('zakelijk@example.nl', 'zakelijk');
        $this->postJson('/api/shop/account/project-lists', ['lines' => [['code' => 'SPR-1', 'qty' => 1]]], $headers)->assertUnprocessable();
        $this->postJson('/api/shop/account/project-lists', ['name' => 'Leeg', 'lines' => []], $headers)->assertUnprocessable();

        $customer = Customer::query()->where('email', 'zakelijk@example.nl')->firstOrFail();
        for ($i = 0; $i < 50; $i++) {
            DB::table('shop_project_lists')->insert(['id' => Str::uuid()->toString(), 'tenant_id' => $customer->tenant_id, 'customer_id' => $customer->id, 'name' => 'L'.$i, 'status' => 'concept', 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->postJson('/api/shop/account/project-lists', ['name' => 'Te veel', 'lines' => [['code' => 'SPR-1', 'qty' => 1]]], $headers)->assertStatus(409)->assertJsonPath('code', 'project_list_limit');
    }

    public function test_an_article_shown_as_not_deliverable_is_not_available_on_the_list(): void
    {
        $headers = $this->account('zakelijk@example.nl', 'zakelijk');
        $id = $this->postJson('/api/shop/account/project-lists', ['name' => 'Tuin', 'lines' => [['code' => 'SPR-1', 'qty' => 1]]], $headers)->assertCreated()->json('list.id');
        $this->assertIsString($id);
        DB::table('articles')->where('code', 'SPR-1')->update(['stock_display' => 'niet_leverbaar']);

        $list = $this->getJson('/api/shop/account/project-lists/'.$id, $headers)->assertOk()
            ->assertJsonPath('list.lines.0.available', false)->assertJsonPath('list.total_excl_cents', 0);
        $this->assertNotSame('SPR-1', $list->json('list.lines.0.name'));
    }
}
