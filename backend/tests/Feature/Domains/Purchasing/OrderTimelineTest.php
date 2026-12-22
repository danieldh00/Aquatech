<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\PurchaseOrderEvent;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Status buttons, dates and logbook of a purchase order (Melding: TAK-0036): one tap sets the status with today's
 * date, the date can be corrected, the logbook keeps the old date, and only placed orders of the own organisation.
 */
final class OrderTimelineTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    /** A placed order of one article; returns its id. */
    private function placedOrder(): string
    {
        $this->fakeStock();
        $supplier = $this->supplier('Irriplast');
        $article = $this->article('A-1');
        $id = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '5']]), 'id');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();

        return $id;
    }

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

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_reading_needs_voorraad_and_changing_needs_the_right_mobiele_app_inkoop(): void
    {
        $id = (string) Str::uuid7();
        $routes = [['GET', "/api/purchasing/orders/{$id}/timeline"], ['POST', "/api/purchasing/orders/{$id}/milestone"], ['PUT', "/api/purchasing/orders/{$id}/dates"]];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
        // The right voorraad reads the timeline (the pc screen shows it); changing it needs the right of the app part.
        $this->stockUser();
        foreach ($routes as [$method, $uri]) {
            $method === 'GET' ? $this->json($method, $uri)->assertNotFound() : $this->json($method, $uri)->assertForbidden();
        }
        $this->appUser();
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri, $method === 'POST' ? ['milestone' => 'gereed'] : ($method === 'PUT' ? ['dates' => ['ready_on' => '2026-12-18']] : []))->assertNotFound();
        }
    }

    public function test_one_tap_sets_the_status_with_today_and_a_later_tap_keeps_the_furthest_milestone(): void
    {
        $this->appUser();
        $id = $this->placedOrder();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13 23:30:00', 'UTC'));

        $this->postJson("/api/purchasing/orders/{$id}/milestone", ['milestone' => 'gereed'])->assertOk()
            ->assertJsonPath('milestone', 'gereed')
            // 23:30 UTC is already the 14th in the Netherlands.
            ->assertJsonPath('dates.ready_on', '2026-12-14')
            ->assertJsonPath('events.0.kind', 'status')
            ->assertJsonPath('events.0.body', 'Status Gereed')
            ->assertJsonPath('events.0.changes.0.field', 'ready_on')
            ->assertJsonPath('events.0.changes.0.from', null);

        // Bevestigd afterwards with an own date: the date is set, the order stays at Gereed.
        $this->postJson("/api/purchasing/orders/{$id}/milestone", ['milestone' => 'bevestigd', 'date' => '2026-12-02'])->assertOk()
            ->assertJsonPath('milestone', 'gereed')
            ->assertJsonPath('dates.confirmed_on', '2026-12-02');
        $this->getJson("/api/purchasing/orders/{$id}/timeline")->assertOk()->assertJsonCount(2, 'events');

        // A double tap changes nothing and writes no second line.
        $this->postJson("/api/purchasing/orders/{$id}/milestone", ['milestone' => 'bevestigd', 'date' => '2026-12-02'])->assertOk()->assertJsonCount(2, 'events');
    }

    public function test_changing_dates_logs_the_old_date_and_nothing_changed_writes_nothing(): void
    {
        $user = $this->appUser();
        $id = $this->placedOrder();
        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['ready_on' => '2026-12-12']])->assertOk();

        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['ready_on' => '2026-12-18', 'shipped_on' => '2026-12-20'], 'note' => 'Nieuwe datum van leverancier'])->assertOk()
            ->assertJsonPath('dates.ready_on', '2026-12-18')
            ->assertJsonPath('dates.shipped_on', '2026-12-20')
            ->assertJsonPath('events.0.kind', 'datums')
            ->assertJsonPath('events.0.body', 'Nieuwe datum van leverancier')
            ->assertJsonPath('events.0.changes.0', ['field' => 'ready_on', 'from' => '2026-12-12', 'to' => '2026-12-18'])
            ->assertJsonPath('events.0.by', $user->name);

        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['ready_on' => '2026-12-18']])->assertOk()->assertJsonCount(2, 'events');
        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['expected_on' => null]])->assertOk()->assertJsonCount(2, 'events');
        $this->assertSame('2026-12-18', DB::table('purchase_orders')->where('id', $id)->value('ready_on'));

        // A note without a new date is still kept in the logbook.
        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['ready_on' => '2026-12-18'], 'note' => 'Leverancier bevestigt de datum'])->assertOk()
            ->assertJsonCount(3, 'events')
            ->assertJsonPath('events.0.body', 'Leverancier bevestigt de datum')
            ->assertJsonPath('events.0.changes', []);
    }

    public function test_wrong_input_is_refused(): void
    {
        $this->appUser();
        $id = $this->placedOrder();
        $this->postJson("/api/purchasing/orders/{$id}/milestone", ['milestone' => 'ontvangen'])->assertUnprocessable()->assertJsonValidationErrors('milestone');
        $this->postJson("/api/purchasing/orders/{$id}/milestone", ['milestone' => 'gereed', 'date' => '18-12-2026'])->assertUnprocessable()->assertJsonValidationErrors('date');
        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['status' => '2026-12-18']])->assertUnprocessable()->assertJsonValidationErrors('dates');
        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['ready_on' => 'morgen']])->assertUnprocessable()->assertJsonValidationErrors('dates.ready_on');
        $this->assertSame(0, PurchaseOrderEvent::query()->count());
    }

    public function test_a_concept_or_cancelled_order_gets_no_status(): void
    {
        $this->appUser();
        $this->fakeStock();
        $supplier = $this->supplier('Bosta');
        $article = $this->article('A-2');
        $id = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '1']]), 'id');

        $this->postJson("/api/purchasing/orders/{$id}/milestone", ['milestone' => 'bevestigd'])->assertConflict()->assertJsonPath('code', 'status');
        $this->postJson("/api/purchasing/orders/{$id}/place")->assertOk();
        $this->postJson("/api/purchasing/orders/{$id}/cancel")->assertOk();
        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['ready_on' => '2026-12-18']])->assertConflict();
    }

    public function test_an_order_of_another_organisation_is_not_found(): void
    {
        $this->appUser();
        $id = $this->placedOrder();
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('purchase_order_lines')->where('order_id', $id)->update(['tenant_id' => $other->id]);
        DB::table('purchase_orders')->where('id', $id)->update(['tenant_id' => $other->id]);

        $this->getJson("/api/purchasing/orders/{$id}/timeline")->assertNotFound();
        $this->postJson("/api/purchasing/orders/{$id}/milestone", ['milestone' => 'gereed'])->assertNotFound();
        $this->putJson("/api/purchasing/orders/{$id}/dates", ['dates' => ['ready_on' => '2026-12-18']])->assertNotFound();
    }
}
