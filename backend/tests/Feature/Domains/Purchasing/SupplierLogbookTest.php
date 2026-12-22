<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Logbook of a supplier (Melding: TAK-0036): the lines of all its purchase orders (with the order number) and the
 * conversations on the supplier itself, newest first; read only with the right voorraad, own organisation only.
 */
final class SupplierLogbookTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /** Gives the installateur role the rights of the mobile app (Mobiele app: inkoop) and signs in. */
    private function appUser(): User
    {
        $role = DB::table('roles')->where('key', 'installateur')->first(['id', 'rights']);
        $this->assertNotNull($role);
        $raw = $role->rights;
        $rights = is_string($raw) ? json_decode($raw, true, 512, JSON_THROW_ON_ERROR) : [];
        $this->assertIsArray($rights);
        DB::table('roles')->where('id', $role->id)->update(['rights' => json_encode([...$rights, 'mobiel.app', 'mobiel.inkoop'], JSON_THROW_ON_ERROR)]);

        return $this->stockUser();
    }

    public function test_the_route_needs_login_and_the_right_voorraad(): void
    {
        $uri = '/api/purchasing/suppliers/'.Str::uuid7().'/logbook';
        $this->getJson($uri)->assertUnauthorized();
        $this->actingAs(User::factory()->withRole('picker')->create());
        $this->getJson($uri)->assertForbidden();
        $this->stockUser();
        $this->getJson($uri)->assertNotFound();
    }

    public function test_shows_the_lines_of_its_orders_and_of_the_supplier_newest_first(): void
    {
        $this->appUser();
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $other = $this->supplier('Bosta');
        $article = $this->article('A-1');
        $id = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '5']]), 'id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        $number = $this->text($this->getJson("/api/purchasing/orders/{$id}"), 'number');
        $otherOrder = $this->text($this->order($other, [['article_id' => $article, 'quantity' => '1']]), 'id');
        $this->postJson("/api/purchasing/orders/{$otherOrder}/place")->assertOk();

        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['ready_on' => '2026-12-18'], 'note' => 'Klaar op 18/12'])->assertOk();
        $this->putJson("/api/purchasing/orders/{$otherOrder}/dates", ['dates' => ['ready_on' => '2026-12-19'], 'note' => 'Andere leverancier'])->assertOk();
        $this->postJson('/api/purchasing/conversations', [
            'supplier_id' => $supplier->id, 'topic' => 'opmerking', 'channel' => 'handmatig', 'body' => 'Nieuwe prijslijst in januari',
            'occurred_at' => now()->addHour()->toIso8601String(),
        ])->assertCreated();

        $this->getJson("/api/purchasing/suppliers/{$supplier->id}/logbook")->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('supplier_id', $supplier->id)
            ->assertJsonCount(2, 'events')
            ->assertJsonPath('events.0.body', 'Nieuwe prijslijst in januari')
            ->assertJsonPath('events.0.order_id', null)
            ->assertJsonPath('events.0.order_number', '')
            ->assertJsonPath('events.1.body', 'Klaar op 18/12')
            ->assertJsonPath('events.1.order_id', $id)
            ->assertJsonPath('events.1.order_number', $number)
            ->assertJsonPath('events.1.changes.0', ['field' => 'ready_on', 'from' => null, 'to' => '2026-12-18']);
    }

    public function test_a_supplier_of_another_organisation_is_not_found(): void
    {
        $this->stockUser();
        $supplier = $this->supplier('Irriplast');
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('suppliers')->where('id', $supplier->id)->update(['tenant_id' => $other->id]);

        $this->getJson("/api/purchasing/suppliers/{$supplier->id}/logbook")->assertNotFound();
    }
}
