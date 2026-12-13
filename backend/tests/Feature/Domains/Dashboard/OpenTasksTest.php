<?php

namespace Tests\Feature\Domains\Dashboard;

use App\Domains\Settings\Modules;
use App\Models\User;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The open tasks of the dashboard block and the bell: only what is open, only with the right. */
final class OpenTasksTest extends TestCase
{
    use RefreshDatabase;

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
}
