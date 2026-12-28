<?php

namespace Tests\Feature\Domains\Dashboard;

use App\Domains\Settings\Modules;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The search box of the sidebar: groups per kind, literal % and _, rights and tenant filter. */
final class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // The shop is off by default.
        app(Modules::class)->update(['webshop' => true]);
    }

    private function customer(string $name, ?string $tenantId = null): string
    {
        $id = (string) Str::uuid();
        DB::table('customers')->insert(['id' => $id, 'tenant_id' => $tenantId ?? app(Tenancy::class)->id(), 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_it_needs_a_login(): void
    {
        $this->getJson('/api/search?q=jansen')->assertUnauthorized();
    }

    public function test_it_finds_a_customer_and_links_to_the_spa_path(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $id = $this->customer('Jan Jansen');

        $response = $this->getJson('/api/search?q=jansen')->assertOk();
        $this->assertSame('klanten', $response->json('groups.0.key'));
        $this->assertSame('/klanten/'.$id, $response->json('groups.0.items.0.href'));
    }

    public function test_a_short_text_finds_nothing_and_wildcards_are_literal(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->customer('Jan Jansen');

        $this->getJson('/api/search?q=j')->assertOk()->assertJson(['groups' => []]);
        $this->getJson('/api/search?q=%25%25')->assertOk()->assertJson(['groups' => []]);
    }

    public function test_a_customer_of_another_tenant_is_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $other = (string) Str::uuid();
        DB::table('tenants')->insert(['id' => $other, 'name' => 'Andere', 'created_at' => now(), 'updated_at' => now()]);
        $this->customer('Jan Vreemd', $other);

        $this->getJson('/api/search?q=vreemd')->assertOk()->assertJson(['groups' => []]);
    }

    public function test_a_user_without_the_rights_gets_no_groups(): void
    {
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->customer('Jan Jansen');

        $this->getJson('/api/search?q=jansen')->assertOk()->assertJson(['groups' => []]);
    }

    public function test_v065_an_order_is_found_on_number_and_name(): void
    {
        $this->actingAs(User::factory()->withRights('verkooporders.inzien')->create());
        $order = $this->order('WEB-2026-0042', 'Piet de Boer');

        foreach (['0042', 'boer', 'web-2026-0042'] as $text) {
            $this->getJson('/api/search?q='.$text)->assertOk()->assertExactJson(['groups' => [[
                'key' => 'bestellingen', 'title' => 'Bestellingen',
                'items' => [['id' => $order, 'title' => 'WEB-2026-0042', 'subtitle' => 'Piet de Boer · Nieuw', 'href' => '/bestellingen/'.$order]],
            ]]]);
        }
    }

    public function test_v063_purchasing_is_found_on_number_reference_container_bill_of_lading_name_and_code(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$supplier, $order, $shipment] = $this->purchasing();

        $expected = [
            'IO-2026-0007' => ['inkooporders', $order, '/inkooporders/'.$order],
            'ref-99' => ['inkooporders', $order, '/inkooporders/'.$order],
            'Z-2026-0003' => ['zendingen', $shipment, '/zendingen/'.$shipment],
            'mscu123' => ['zendingen', $shipment, '/zendingen/'.$shipment],
            'bl-777' => ['zendingen', $shipment, '/zendingen/'.$shipment],
            'pomp & co' => ['leveranciers', $supplier, '/leveranciers?zoek=Pomp%20%26%20Co'],
            'pmp1' => ['leveranciers', $supplier, '/leveranciers?zoek=Pomp%20%26%20Co'],
        ];
        foreach ($expected as $text => [$key, $id, $href]) {
            $response = $this->getJson('/api/search?q='.rawurlencode($text))->assertOk();
            $this->assertSame([$key], $response->json('groups.*.key'), $text);
            $this->assertSame([$id, $href], [$response->json('groups.0.items.0.id'), $response->json('groups.0.items.0.href')], $text);
        }
        $this->getJson('/api/search?q=ref-99')->assertJsonPath('groups.0.items.0.subtitle', 'Pomp & Co · REF-99');
    }

    public function test_an_archived_supplier_is_not_found(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        [$supplier] = $this->purchasing();
        DB::table('suppliers')->where('id', $supplier)->update(['archived_at' => now()]);

        $this->getJson('/api/search?q=pmp1')->assertOk()->assertExactJson(['groups' => []]);
    }

    public function test_orders_and_purchasing_stay_hidden_without_their_right(): void
    {
        $this->order('GEHEIM-1', 'Geheim');
        $this->purchasing('GEHEIM');

        // Every other right that opens a search group, but not these two.
        $this->actingAs(User::factory()->withRights('klanten.inzien', 'offertes.inzien', 'werkorders.inzien', 'facturen.inzien', 'artikelen.inzien', 'voorraad.volledig')->create());
        $this->getJson('/api/search?q=geheim')->assertOk()->assertExactJson(['groups' => []]);

        // The right on orders does not open purchasing.
        $this->actingAs(User::factory()->withRights('verkooporders.volledig')->create());
        $this->assertSame(['bestellingen'], $this->getJson('/api/search?q=geheim')->assertOk()->json('groups.*.key'));

        $this->actingAs(User::factory()->admin()->create());
        $this->assertSame(['bestellingen', 'inkooporders', 'zendingen', 'leveranciers'], $this->getJson('/api/search?q=geheim')->assertOk()->json('groups.*.key'));
    }

    public function test_orders_and_purchasing_stay_hidden_when_their_module_is_off(): void
    {
        $this->order('GEHEIM-1', 'Geheim');
        $this->purchasing('GEHEIM');
        app(Modules::class)->update(['webshop' => false, 'voorraad' => false]);

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/search?q=geheim')->assertOk()->assertExactJson(['groups' => []]);
    }

    public function test_orders_and_purchasing_of_another_tenant_are_not_found(): void
    {
        $other = (string) Str::uuid();
        DB::table('tenants')->insert(['id' => $other, 'name' => 'Andere', 'created_at' => now(), 'updated_at' => now()]);
        $this->order('VREEMD-1', 'Vreemd', $other);
        $this->purchasing('VREEMD', $other);

        $this->actingAs(User::factory()->admin()->create());
        $this->getJson('/api/search?q=vreemd')->assertOk()->assertExactJson(['groups' => []]);
    }

    private function order(string $number, string $name, ?string $tenantId = null): string
    {
        $id = (string) Str::uuid();
        DB::table('web_orders')->insert([
            'id' => $id, 'tenant_id' => $tenantId ?? app(Tenancy::class)->id(), 'number' => $number, 'customer_group' => 'particulier', 'payment_method' => 'rekening', 'name' => $name, 'email' => 'jan@example.nl',
            'shipping_method' => 'dpd', 'prices_excl' => false, 'address' => '{}', 'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'status' => 'nieuw', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    /**
     * A supplier with a purchase order and an inbound shipment; with a word, all three carry only that word.
     *
     * @return array{string, string, string}
     */
    private function purchasing(?string $word = null, ?string $tenantId = null): array
    {
        [$supplier, $order, $shipment] = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        $base = ['tenant_id' => $tenantId ?? app(Tenancy::class)->id(), 'created_at' => now(), 'updated_at' => now()];
        DB::table('suppliers')->insert([...$base, 'id' => $supplier, 'name' => $word ?? 'Pomp & Co', 'code' => $word === null ? 'PMP1' : '']);
        DB::table('purchase_orders')->insert([...$base, 'id' => $order, 'number' => $word ?? 'IO-2026-0007', 'supplier_id' => $supplier, 'supplier_reference' => $word === null ? 'REF-99' : '']);
        DB::table('shipments')->insert([...$base, 'id' => $shipment, 'number' => $word ?? 'Z-2026-0003', 'container_number' => $word === null ? 'MSCU1234567' : '', 'bill_of_lading' => $word === null ? 'BL-777' : '']);

        return [$supplier, $order, $shipment];
    }
}
