<?php

namespace Tests\Feature\Domains\Dashboard;

use App\Domains\Settings\Modules;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrderRows;
use Tests\TestCase;

/** The open tasks of the dashboard block and the bell: only what is open, only with the right. */
final class OpenTasksTest extends TestCase
{
    use OrderRows, RefreshDatabase;

    public function test_it_needs_a_login(): void
    {
        $this->getJson('/api/tasks')->assertUnauthorized();
    }

    public function test_nothing_open_gives_no_tasks(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->getJson('/api/tasks')->assertOk()->assertExactJson(['tasks' => []]);
    }

    public function test_a_new_webshop_order_is_a_task_that_links_to_the_order(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['webshop' => true]);
        $id = (string) Str::uuid();
        DB::table('web_orders')->insert([
            'id' => $id, 'tenant_id' => app(Tenancy::class)->id(), 'number' => 'WEB-2026-0001', 'customer_group' => 'particulier', 'status' => 'nieuw',
            'payment_method' => 'online', 'name' => 'Jan Jansen', 'email' => 'jan@example.com', 'address' => '{}', 'shipping_method' => 'dpd',
            'prices_excl' => false, 'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->getJson('/api/tasks')->assertOk();
        $this->assertSame('bestellingen', $response->json('tasks.0.key'));
        $this->assertSame(1, $response->json('tasks.0.count'));
        $this->assertSame('/bestellingen/'.$id, $response->json('tasks.0.items.0.route'));
    }

    public function test_an_order_of_just_after_midnight_shows_the_dutch_day(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['webshop' => true]);
        $id = $this->newOrder(app(Tenancy::class)->id());
        DB::table('web_orders')->where('id', $id)->update(['created_at' => '2026-12-22 23:30:00+00']);

        $this->getJson('/api/tasks')->assertOk()->assertJsonPath('tasks.0.items.0.meta', fn (mixed $meta): bool => is_string($meta) && str_starts_with($meta, '23 dec 2026 · € '));
    }

    public function test_an_unsent_invoice_is_a_task_until_the_customer_has_it(): void
    {
        // Melding: TAK-0129 (deposit invoices) and TAK-0540 (every invoice).
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['facturen' => true]);
        $tenantId = app(Tenancy::class)->id();
        $unsent = $this->depositInvoice($tenantId, 'F2026-0001', []);
        $this->depositInvoice($tenantId, 'F2026-0002', ['sent_at' => now()]);
        $this->depositInvoice($tenantId, 'F2026-0003', ['paid_at' => now(), 'status' => 'betaald']);
        $this->depositInvoice($tenantId, 'F2026-0004', ['deposit' => null]);
        $this->depositInvoice($tenantId, 'F2026-0005', ['handed_over_at' => now()]);
        $this->depositInvoice($tenantId, 'F2026-0006', ['send_error' => 'Geen e-mailadres']);
        $other = (string) Str::uuid();
        DB::table('tenants')->insert(['id' => $other, 'name' => 'Andere', 'created_at' => now(), 'updated_at' => now()]);
        $this->depositInvoice($other, 'F2026-0001', []);

        $response = $this->getJson('/api/tasks')->assertOk()->assertJsonPath('tasks.0.key', 'mail-factuur')->assertJsonPath('tasks.0.count', 1)
            ->assertJsonPath('tasks.1.key', 'facturen-versturen')->assertJsonPath('tasks.1.title', 'Facturen versturen')->assertJsonPath('tasks.1.count', 2)
            ->assertJsonPath('tasks.1.route', '/facturen?status=niet_verstuurd')->assertJsonPath('tasks.1.items.0.meta', 'Nog niet naar de klant gestuurd');
        $this->assertContains('/facturen/'.$unsent, (array) $response->json('tasks.1.items.*.route'));

        $this->actingAs(User::factory()->withRole('installateur')->create());
        $this->assertNotContains('facturen-versturen', $this->taskKeys());
    }

    /** @param  array<string, mixed>  $extra */
    private function depositInvoice(string $tenantId, string $number, array $extra): string
    {
        $id = (string) Str::uuid();
        DB::table('invoices')->insert([
            'id' => $id, 'tenant_id' => $tenantId, 'number' => $number, 'status' => 'definitief', 'kind' => 'factuur',
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addDays(14)->toDateString(), 'customer' => '{}', 'customer_name' => 'Jan Tuin', 'total_cents' => 12100,
            'vat_breakdown' => '[]', 'deposit' => '{"quote_number":"O2026-0001"}', 'finalized_at' => now(), 'created_at' => now(), 'updated_at' => now(), ...$extra,
        ]);

        return $id;
    }

    /** @return list<string> */
    private function taskKeys(): array
    {
        $tasks = $this->getJson('/api/tasks')->assertOk()->json('tasks');
        $this->assertIsArray($tasks);

        return array_values(array_map(static fn (mixed $task): string => is_array($task) && is_string($task['key'] ?? null) ? $task['key'] : '', $tasks));
    }

    private function newOrder(string $tenantId): string
    {
        $id = (string) Str::uuid();
        DB::table('web_orders')->insert([
            'id' => $id, 'tenant_id' => $tenantId, 'number' => 'WEB-2026-'.random_int(1000, 9999), 'customer_group' => 'particulier', 'status' => 'nieuw',
            'payment_method' => 'online', 'name' => 'Jan Jansen', 'email' => 'jan@example.com', 'address' => '{}', 'shipping_method' => 'dpd',
            'prices_excl' => false, 'excl_cents' => 1000, 'vat_cents' => 210, 'total_incl_cents' => 1210, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    public function test_an_order_of_another_tenant_is_not_counted(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['webshop' => true]);
        $other = (string) Str::uuid();
        DB::table('tenants')->insert(['id' => $other, 'name' => 'Andere', 'created_at' => now(), 'updated_at' => now()]);
        $this->newOrder($other);

        $this->getJson('/api/tasks')->assertOk()->assertExactJson(['tasks' => []]);
    }

    public function test_a_user_without_the_rights_sees_no_tasks(): void
    {
        $this->actingAs(User::factory()->withRights('nieuws.inzien')->create());
        app(Modules::class)->update(['webshop' => true]);
        $this->newOrder(app(Tenancy::class)->id());

        $this->getJson('/api/tasks')->assertOk()->assertExactJson(['tasks' => []]);
    }

    public function test_an_old_shipment_without_a_final_invoice_is_a_not_invoiced_task(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['webshop' => true]);
        $tenantId = app(Tenancy::class)->id();
        $orderId = $this->newOrder($tenantId);
        DB::table('web_order_shipments')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'web_order_id' => $orderId, 'number' => 1, 'carrier' => 'dpd',
            'created_at' => now()->subDays(31), 'updated_at' => now()->subDays(31),
        ]);

        $this->assertContains('nog-niet-gefactureerd', $this->taskKeys());
    }

    public function test_a_recent_shipment_is_not_a_not_invoiced_task(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        app(Modules::class)->update(['webshop' => true]);
        $tenantId = app(Tenancy::class)->id();
        $orderId = $this->newOrder($tenantId);
        DB::table('web_order_shipments')->insert([
            'id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'web_order_id' => $orderId, 'number' => 1, 'carrier' => 'dpd',
            'created_at' => now()->subDays(5), 'updated_at' => now()->subDays(5),
        ]);

        $this->assertNotContains('nog-niet-gefactureerd', $this->taskKeys());
    }

    public function test_only_someone_who_can_do_the_task_gets_it(): void
    {
        // Melding: TAK-0429. An installer with only "Inzien" saw work orders to plan and articles to categorise.
        app(Modules::class)->update(['planning' => true, 'werkorders' => true, 'voorraad' => true, 'webshop' => true]);
        $tenantId = app(Tenancy::class)->id();
        $this->workOrderRow();
        DB::table('articles')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'code' => 'ZC-1', 'name' => 'Zonder categorie']);
        $this->newOrder($tenantId);

        $this->actingAs(User::factory()->withRights('planning.inzien', 'artikelen.inzien', 'verkooporders.inzien')->create());
        $this->assertSame([], $this->taskKeys());

        $this->actingAs(User::factory()->withRights('planning.bewerken', 'artikelen.bewerken', 'verkooporders.bewerken')->create());
        $this->assertSame(['in-te-plannen', 'bestellingen', 'zonder-categorie'], $this->taskKeys());
    }
}
