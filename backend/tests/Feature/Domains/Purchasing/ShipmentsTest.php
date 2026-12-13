<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Shipments\Shipment;
use App\Domains\Purchasing\Shipments\ShipmentSchedule;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Shipments of purchase orders (Melding: TAK-0033): rights, the tenant, linking orders and the calculated dates.
 */
final class ShipmentsTest extends TestCase
{
    use PurchasingTestHelpers, RefreshDatabase;

    public function test_every_route_needs_login_and_the_right_voorraad(): void
    {
        $id = (string) Str::uuid7();
        $routes = [
            ['GET', '/api/purchasing/shipments'], ['POST', '/api/purchasing/shipments'], ['GET', "/api/purchasing/shipments/{$id}"],
            ['PUT', "/api/purchasing/shipments/{$id}"], ['DELETE', "/api/purchasing/shipments/{$id}"], ['GET', "/api/purchasing/orders/{$id}/shipments"],
        ];
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }
        $this->actingAs(User::factory()->withRole('picker')->create());
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_a_shipment_of_another_organisation_or_an_unknown_one_is_not_found(): void
    {
        $this->stockUser();
        $shipmentId = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $other = Tenant::query()->create(['name' => 'Andere organisatie']);
        DB::table('shipments')->where('id', $shipmentId)->update(['tenant_id' => $other->id]);

        foreach ([$shipmentId, (string) Str::uuid7()] as $id) {
            $this->getJson("/api/purchasing/shipments/{$id}")->assertNotFound();
            $this->putJson("/api/purchasing/shipments/{$id}", [])->assertNotFound();
            $this->deleteJson("/api/purchasing/shipments/{$id}")->assertNotFound();
            $this->getJson("/api/purchasing/orders/{$id}/shipments")->assertNotFound();
        }
        $this->getJson('/api/purchasing/shipments')->assertOk()->assertJsonCount(0, 'shipments');
    }

    public function test_input_is_checked(): void
    {
        $this->stockUser();
        $this->postJson('/api/purchasing/shipments', ['status' => 'kwijt'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->postJson('/api/purchasing/shipments', ['eta_on' => '18/12'])->assertUnprocessable()->assertJsonValidationErrors('eta_on');
        $this->postJson('/api/purchasing/shipments', ['transit_days' => -1])->assertUnprocessable()->assertJsonValidationErrors('transit_days');
        $this->postJson('/api/purchasing/shipments', ['tracking_url' => 'javascript:alert(1)'])->assertUnprocessable()->assertJsonValidationErrors('tracking_url');
        $this->postJson('/api/purchasing/shipments', ['order_ids' => [(string) Str::uuid7()]])->assertUnprocessable()->assertJsonValidationErrors('order_ids');
    }

    public function test_a_shipment_calculates_the_expected_delivery_and_follows_a_manual_eta(): void
    {
        $this->stockUser();
        $created = $this->postJson('/api/purchasing/shipments', [
            'transport_type' => 'container_40ft', 'container_number' => 'MSKU1234567', 'production_start_on' => '2026-12-01',
            'production_days' => 20, 'transit_days' => 35, 'handling_days' => 3, 'free_time_days' => 7,
        ])->assertCreated()
            ->assertJsonPath('number', 'ZD'.now('Europe/Amsterdam')->format('Y').'-0001')
            ->assertJsonPath('schedule.ready_on', '2026-12-21')
            ->assertJsonPath('schedule.arrival_on', '2027-01-25')
            ->assertJsonPath('schedule.delivery_on', '2027-01-28')
            ->assertJsonPath('schedule.pickup_deadline_on', '2027-02-01');
        $id = $this->text($created, 'id');

        // A delay: the manual ETA wins over the calculation and moves delivery and the free-time deadline.
        $this->putJson("/api/purchasing/shipments/{$id}", ['eta_on' => '2027-02-10'])->assertOk()
            ->assertJsonPath('schedule.arrival_on', '2027-02-10')
            ->assertJsonPath('schedule.arrival_actual', false)
            ->assertJsonPath('schedule.delivery_on', '2027-02-13')
            ->assertJsonPath('schedule.pickup_deadline_on', '2027-02-17');
        // The real arrival wins over the ETA.
        $this->putJson("/api/purchasing/shipments/{$id}", ['arrival_on' => '2027-02-08', 'status' => 'aangekomen'])->assertOk()
            ->assertJsonPath('schedule.arrival_on', '2027-02-08')
            ->assertJsonPath('schedule.arrival_actual', true);
    }

    public function test_the_schedule_is_empty_while_the_inputs_are_unknown_and_counts_days_to_the_deadline(): void
    {
        $schedule = new ShipmentSchedule;
        $empty = $schedule->dates(new Shipment(['handling_days' => 0]));
        $this->assertNull($empty['arrival_on']);
        $this->assertNull($empty['delivery_on']);
        $this->assertNull($empty['days_until_pickup_deadline']);

        $shipment = new Shipment(['eta_on' => '2026-12-20', 'free_time_days' => 5, 'handling_days' => 0]);
        $today = CarbonImmutable::parse('2026-12-23', 'Europe/Amsterdam');
        $this->assertSame(2, $schedule->dates($shipment, $today)['days_until_pickup_deadline']);
        $this->assertSame(-3, $schedule->dates($shipment, $today->addDays(5))['days_until_pickup_deadline']);
    }

    public function test_orders_can_be_linked_split_over_shipments_and_replaced(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $first = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '2']]), 'id');
        $second = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '3']]), 'id');

        $shipment = $this->text($this->postJson('/api/purchasing/shipments', ['order_ids' => [$first, $second, $first], 'transit_days' => 10, 'eta_on' => '2027-01-05'])->assertCreated()->assertJsonCount(2, 'orders'), 'id');
        // An order in two shipments (partial delivery).
        $other = $this->text($this->postJson('/api/purchasing/shipments', ['order_ids' => [$first], 'eta_on' => '2027-02-05'])->assertCreated(), 'id');

        $this->getJson("/api/purchasing/orders/{$first}/shipments")->assertOk()
            ->assertJsonCount(2, 'shipments')->assertJsonPath('expected_delivery_on', '2027-02-05');
        $this->getJson("/api/purchasing/orders/{$second}/shipments")->assertOk()->assertJsonPath('expected_delivery_on', '2027-01-05');

        $this->putJson("/api/purchasing/shipments/{$shipment}", ['order_ids' => [$second]])->assertOk()
            ->assertJsonCount(1, 'orders')->assertJsonPath('orders.0.id', $second)->assertJsonPath('orders.0.number', fn ($number) => is_string($number) && str_starts_with($number, 'IO'));
        $this->getJson("/api/purchasing/orders/{$first}/shipments")->assertJsonCount(1, 'shipments');

        // A cancelled shipment no longer counts for the expected delivery.
        $this->putJson("/api/purchasing/shipments/{$other}", ['status' => 'geannuleerd'])->assertOk();
        $this->getJson("/api/purchasing/orders/{$first}/shipments")->assertJsonPath('expected_delivery_on', null);
    }

    public function test_a_cancelled_order_cannot_be_linked_and_only_planned_shipments_are_deleted(): void
    {
        $this->stockUser();
        $supplier = $this->supplier();
        $article = $this->article('A-1');
        $order = $this->text($this->order($supplier, [['article_id' => $article, 'quantity' => '2']]), 'id');
        $this->postJson("/api/purchasing/orders/{$order}/cancel")->assertOk();
        $this->postJson('/api/purchasing/shipments', ['order_ids' => [$order]])->assertUnprocessable()->assertJsonValidationErrors('order_ids');

        $shipment = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        // A refused order list leaves the other fields unchanged.
        $this->putJson("/api/purchasing/shipments/{$shipment}", ['status' => 'onderweg', 'order_ids' => [$order]])->assertUnprocessable();
        $this->getJson("/api/purchasing/shipments/{$shipment}")->assertJsonPath('status', 'gepland');
        $this->putJson("/api/purchasing/shipments/{$shipment}", ['status' => 'onderweg'])->assertOk();
        $this->deleteJson("/api/purchasing/shipments/{$shipment}")->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->putJson("/api/purchasing/shipments/{$shipment}", ['status' => 'geannuleerd'])->assertOk();
        $this->deleteJson("/api/purchasing/shipments/{$shipment}")->assertOk();
        $this->getJson("/api/purchasing/shipments/{$shipment}")->assertNotFound();
    }

    public function test_the_list_filters_on_status(): void
    {
        $this->stockUser();
        $this->postJson('/api/purchasing/shipments', ['eta_on' => '2027-03-01'])->assertCreated();
        $this->postJson('/api/purchasing/shipments', ['eta_on' => '2027-01-01'])->assertCreated();
        $done = $this->text($this->postJson('/api/purchasing/shipments', [])->assertCreated(), 'id');
        $this->putJson("/api/purchasing/shipments/{$done}", ['status' => 'ontvangen'])->assertOk();

        $this->getJson('/api/purchasing/shipments?status=open')->assertOk()->assertJsonCount(2, 'shipments')
            ->assertJsonPath('shipments.0.schedule.arrival_on', '2027-01-01');
        $this->getJson('/api/purchasing/shipments?status=ontvangen')->assertOk()->assertJsonCount(1, 'shipments');
        $this->getJson('/api/purchasing/shipments?status=kwijt')->assertUnprocessable();
    }
}
