<?php

namespace Tests\Feature\Domains\Dashboard;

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
}
