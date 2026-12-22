<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\PurchaseOrderEvent;
use App\Domains\Suppliers\Supplier;
use App\Domains\Suppliers\SupplierContact;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Gesprek vastleggen in the mobile app (Melding: TAK-0036): a conversation shared from WhatsApp or pasted is matched to
 * a supplier and its open orders, and saving it writes a logbook line and changes the ticked dates of the order.
 */
final class ConversationTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /** Signs in a user whose role has voorraad and the rights of the mobile app (Mobiele app: inkoop). */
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

    /** A placed order of one article at the supplier; returns its id. */
    private function placedOrder(Supplier $supplier, string $code = 'A-1'): string
    {
        $article = $this->article($code);
        $id = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '5']]), 'id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();

        return $id;
    }

    /** A contact person of the supplier. */
    private function contact(Supplier $supplier, string $name, string $mobile): void
    {
        $contact = new SupplierContact(['name' => $name, 'role' => 'verkoop', 'email' => '', 'phone' => '', 'mobile' => $mobile, 'sort' => 0]);
        $contact->supplier_id = $supplier->id;
        $contact->save();
    }

    /**
     * A conversation to save, with the given changes.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function conversation(Supplier $supplier, array $extra = []): array
    {
        return [
            'supplier_id' => $supplier->id,
            'topic' => 'nieuwe_datum',
            'channel' => 'whatsapp',
            'body' => 'De pompen komen 18/12 binnen.',
            'occurred_at' => '2026-12-16T10:15:00+01:00',
            ...$extra,
        ];
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_routes_need_login_and_the_right_mobiele_app_inkoop(): void
    {
        $routes = ['/api/purchasing/conversations/recognize', '/api/purchasing/conversations'];
        foreach ($routes as $uri) {
            $this->postJson($uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($routes as $uri) {
            $this->postJson($uri)->assertForbidden();
        }
        $this->stockUser();
        foreach ($routes as $uri) {
            $this->postJson($uri)->assertForbidden();
        }
        $this->appUser();
        $this->postJson('/api/purchasing/conversations/recognize', ['text' => 'hallo'])->assertOk()->assertJsonPath('suppliers', []);
        $this->postJson('/api/purchasing/conversations', [])->assertUnprocessable();
    }

    public function test_recognises_the_supplier_by_phone_name_contact_and_order_number(): void
    {
        $this->appUser();
        $this->fakeStock();
        $irriplast = $this->supplier('Irriplast B.V.');
        $bosta = $this->supplier('Bosta');
        $bosta->forceFill(['phone' => '0341-123456789'])->save();
        $this->contact($irriplast, 'Kees Janssen', '06-12345678');
        $irriplastOrder = $this->placedOrder($irriplast, 'A-1');
        $this->placedOrder($bosta, 'A-2');
        $number = $this->text($this->getJson("/api/purchasing/orders/{$irriplastOrder}"), 'number');

        // The mobile number of the contact, written the international way.
        $this->postJson('/api/purchasing/conversations/recognize', ['text' => '[16-12 10:15] +31 6 1234 5678: komt 18/12'])
            ->assertOk()
            ->assertJsonPath('suppliers.0.id', $irriplast->id)
            ->assertJsonPath('suppliers.0.reasons', ['telefoon'])
            ->assertJsonPath('suppliers.0.orders.0.id', $irriplastOrder)
            ->assertJsonCount(1, 'suppliers');
        // The name without its legal form, and a contact person.
        $this->postJson('/api/purchasing/conversations/recognize', ['text' => 'Kees Janssen van Irriplast: levering schuift'])
            ->assertOk()
            ->assertJsonPath('suppliers.0.id', $irriplast->id)
            ->assertJsonPath('suppliers.0.reasons', ['naam', 'contactpersoon']);
        // An order number points at its supplier and is marked.
        $this->postJson('/api/purchasing/conversations/recognize', ['text' => "Bosta: order {$number} komt vrijdag"])
            ->assertOk()
            ->assertJsonPath('suppliers.0.id', $irriplast->id)
            ->assertJsonPath('suppliers.0.orders.0.mentioned', true)
            ->assertJsonPath('suppliers.1.id', $bosta->id);
        // A supplier picked by hand comes first.
        $this->postJson('/api/purchasing/conversations/recognize', ['text' => 'Irriplast', 'supplier_id' => $bosta->id])
            ->assertOk()
            ->assertJsonPath('suppliers.0.id', $bosta->id)
            ->assertJsonPath('suppliers.0.reasons', ['gekozen']);
        $this->postJson('/api/purchasing/conversations/recognize', ['text' => '', 'supplier_id' => (string) Str::uuid7()])
            ->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
    }

    public function test_saving_on_an_order_changes_the_ticked_dates_and_keeps_the_old_date(): void
    {
        $user = $this->appUser();
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $id = $this->placedOrder($supplier);
        // The date change lies before the conversation (10:15 on the 16th), so the conversation is the newest line.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 12:00:00', 'UTC'));
        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['expected_on' => '2026-12-12']])->assertOk();

        $this->postJson('/api/purchasing/conversations', $this->conversation($supplier, ['purchase_order_id' => $id, 'dates' => ['expected_on' => '2026-12-18']]))
            ->assertCreated()
            ->assertJsonPath('purchase_order_id', $id);

        $this->getJson("/api/purchasing/orders/{$id}/timeline")
            ->assertOk()
            ->assertJsonPath('dates.expected_on', '2026-12-18')
            ->assertJsonPath('events.0.kind', 'gesprek')
            ->assertJsonPath('events.0.topic', 'nieuwe_datum')
            ->assertJsonPath('events.0.channel', 'whatsapp')
            ->assertJsonPath('events.0.body', 'De pompen komen 18/12 binnen.')
            ->assertJsonPath('events.0.changes', [['field' => 'expected_on', 'from' => '2026-12-12', 'to' => '2026-12-18']])
            ->assertJsonPath('events.0.by', $user->name);
    }

    public function test_saving_without_an_order_is_a_supplier_line_and_changes_no_dates(): void
    {
        $this->appUser();
        $supplier = $this->supplier('Irriplast');

        $this->postJson('/api/purchasing/conversations', $this->conversation($supplier, ['topic' => 'prijs', 'channel' => 'plakken']))
            ->assertCreated()
            ->assertJsonPath('purchase_order_id', null);
        $event = PurchaseOrderEvent::query()->sole();
        $this->assertSame($supplier->id, $event->supplier_id);
        $this->assertSame('prijs', $event->topic);

        $this->postJson('/api/purchasing/conversations', $this->conversation($supplier, ['dates' => ['expected_on' => '2026-12-18']]))
            ->assertConflict()->assertJsonPath('code', 'order');
    }

    public function test_the_order_must_be_open_and_of_that_supplier(): void
    {
        $this->appUser();
        $this->fakeStock();
        $irriplast = $this->supplier('Irriplast');
        $bosta = $this->supplier('Bosta');
        $id = $this->placedOrder($irriplast);

        $this->postJson('/api/purchasing/conversations', $this->conversation($bosta, ['purchase_order_id' => $id]))
            ->assertConflict()->assertJsonPath('code', 'supplier');
        $this->postJson("/api/purchasing/orders/{$id}/cancel")->assertOk();
        $this->postJson('/api/purchasing/conversations', $this->conversation($irriplast, ['purchase_order_id' => $id]))
            ->assertConflict()->assertJsonPath('code', 'status');
        $this->postJson('/api/purchasing/conversations', $this->conversation($irriplast, ['topic' => 'onzin']))
            ->assertUnprocessable()->assertJsonValidationErrors('topic');
        $this->postJson('/api/purchasing/conversations', $this->conversation($irriplast, ['occurred_at' => 'gisteren', 'dates' => ['expected_on' => '18-12']]))
            ->assertUnprocessable()->assertJsonValidationErrors(['occurred_at', 'dates.expected_on']);
        $this->postJson('/api/purchasing/conversations', $this->conversation($irriplast, ['purchase_order_id' => (string) Str::uuid7()]))
            ->assertUnprocessable()->assertJsonValidationErrors('purchase_order_id');
        $this->assertSame(0, PurchaseOrderEvent::query()->where('kind', 'gesprek')->count());
    }

    public function test_a_supplier_or_order_of_another_organisation_is_not_seen(): void
    {
        $this->appUser();
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $id = $this->placedOrder($supplier);
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('purchase_order_lines')->where('order_id', $id)->update(['tenant_id' => $other->id]);
        DB::table('purchase_orders')->where('id', $id)->update(['tenant_id' => $other->id]);
        DB::table('suppliers')->where('id', $supplier->id)->update(['tenant_id' => $other->id]);

        $this->postJson('/api/purchasing/conversations/recognize', ['text' => 'Irriplast'])->assertOk()->assertJsonPath('suppliers', []);
        $this->postJson('/api/purchasing/conversations/recognize', ['text' => '', 'supplier_id' => $supplier->id])->assertUnprocessable();
        $this->postJson('/api/purchasing/conversations', $this->conversation($supplier))->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $own = $this->supplier('Bosta');
        $this->postJson('/api/purchasing/conversations', $this->conversation($own, ['purchase_order_id' => $id]))->assertUnprocessable()->assertJsonValidationErrors('purchase_order_id');
    }
}
