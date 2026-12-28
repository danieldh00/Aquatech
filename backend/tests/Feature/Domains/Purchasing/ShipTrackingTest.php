<?php

namespace Tests\Feature\Domains\Purchasing;

use App\Domains\Purchasing\Shipments\Ais\AisFeed;
use App\Domains\Purchasing\Shipments\Ais\AisSettings;
use App\Domains\Purchasing\Shipments\Ais\PortName;
use App\Domains\Purchasing\Shipments\Ais\ShipTracking;
use App\Domains\Purchasing\Shipments\Shipment;
use App\Domains\Purchasing\Shipments\ShipmentLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Ship tracking by AIS (Melding: TAK-0088): the settings (key never returned), reading ship static data, the ETA of the
 * last leg on the shipment, a manual ETA that wins, and a silent feed that keeps the last known ETA.
 */
final class ShipTrackingTest extends TestCase
{
    use RefreshDatabase;

    /** @param list<array<string, mixed>> $messages */
    private function feed(array $messages, ?string $error = null): FakeAisFeed
    {
        return new FakeAisFeed($messages, $error);
    }

    /** @return array<string, mixed> */
    private function staticData(int $imo, int $mmsi, int $month, int $day, string $destination = 'NLRTM'): array
    {
        return ['MessageType' => 'ShipStaticData', 'MetaData' => ['MMSI' => $mmsi], 'Message' => ['ShipStaticData' => [
            'ImoNumber' => $imo, 'UserID' => $mmsi, 'Destination' => $destination, 'Eta' => ['Month' => $month, 'Day' => $day, 'Hour' => 10, 'Minute' => 30],
        ]]];
    }

    private function enable(): void
    {
        app(AisSettings::class)->save(true, 'sleutel-123');
    }

    /** @return array{0: Shipment, 1: ShipmentLeg, 2: ShipmentLeg} */
    private function shipmentWithLegs(): array
    {
        $shipment = Shipment::query()->create(['number' => 'ZD-9001', 'status' => Shipment::UNDERWAY, 'transport_type' => 'container_40ft', 'discharge_port' => 'Rotterdam']);
        $first = ShipmentLeg::query()->create(['shipment_id' => $shipment->id, 'position' => 1, 'vessel' => 'MSC Anna', 'vessel_imo' => '9776418']);
        $last = ShipmentLeg::query()->create(['shipment_id' => $shipment->id, 'position' => 2, 'vessel' => 'Maersk Elba', 'vessel_imo' => '9632105']);

        return [$shipment, $first, $last];
    }

    public function test_settings_need_the_right_beheer_and_never_return_the_key(): void
    {
        $this->getJson('/api/admin/ais-stream')->assertUnauthorized();
        $this->actingAs(User::factory()->withRights('voorraad.volledig')->create());
        $this->getJson('/api/admin/ais-stream')->assertForbidden();
        $this->putJson('/api/admin/ais-stream', ['enabled' => true])->assertForbidden();
        $this->postJson('/api/admin/ais-stream/test')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create());
        $this->putJson('/api/admin/ais-stream', ['enabled' => true, 'api_key' => 'geheim-1'])->assertOk()
            ->assertJsonPath('ais.enabled', true)->assertJsonPath('ais.api_key_set', true)->assertJsonPath('ais.ready', true)->assertJsonMissingPath('ais.api_key');
        $this->putJson('/api/admin/ais-stream', ['enabled' => false])->assertOk()->assertJsonPath('ais.api_key_set', true)->assertJsonPath('ais.ready', false);
        $this->assertSame('geheim-1', app(AisSettings::class)->apiKey());
        $this->assertStringNotContainsString('geheim-1', (string) json_encode(DB::table('settings')->get()->all()));
    }

    public function test_the_eta_of_the_last_leg_goes_to_the_shipment_and_the_mmsi_is_kept(): void
    {
        $this->enable();
        [$shipment, $first, $last] = $this->shipmentWithLegs();
        $now = CarbonImmutable::parse('2026-12-10 08:00:00', 'UTC');
        $this->app->instance(AisFeed::class, $this->feed([
            $this->staticData(1111111, 999000001, 12, 20),
            $this->staticData(9776418, 247000001, 12, 14, 'ESALG'),
            $this->staticData(9632105, 205000002, 12, 16),
        ]));

        $result = app(ShipTracking::class)->poll(1, $now);

        $this->assertSame(['updated' => 2, 'error' => null], $result);
        $this->assertSame('247000001', $first->refresh()->mmsi);
        $this->assertSame('ESALG', $first->ais_destination);
        $this->assertSame('2026-12-14 10:30', $first->ais_eta_at?->format('Y-m-d H:i'));
        $shipment->refresh();
        $this->assertSame('2026-12-16', $shipment->ais_eta_on?->toDateString());
        $this->assertNull($shipment->eta_on);
        $this->actingAs(User::factory()->admin()->create());
        $this->assertSame('2026-12-16', $this->getJson("/api/purchasing/shipments/{$shipment->id}")->json('schedule.arrival_on'));
    }

    public function test_a_manual_eta_wins_over_the_ais_eta_and_a_silent_feed_keeps_the_last_known_eta(): void
    {
        $this->enable();
        [$shipment, , $last] = $this->shipmentWithLegs();
        $this->actingAs(User::factory()->admin()->create());
        $now = CarbonImmutable::parse('2026-12-10 08:00:00', 'UTC');
        $this->app->instance(AisFeed::class, $this->feed([$this->staticData(9632105, 205000002, 12, 16)]));
        app(ShipTracking::class)->poll(1, $now);
        $this->assertSame('2026-12-16', $shipment->refresh()->ais_eta_on?->toDateString());

        $this->putJson("/api/purchasing/shipments/{$shipment->id}", ['eta_on' => '2026-12-20'])->assertOk()->assertJsonPath('schedule.arrival_on', '2026-12-20');

        // Second round: the ship is out of coverage and reports nothing; the ETA stays.
        $this->app->instance(AisFeed::class, $this->feed([]));
        app(ShipTracking::class)->poll(1, $now->addHour());
        $this->assertSame('2026-12-16', $shipment->refresh()->ais_eta_on?->toDateString());
        $this->assertSame('205000002', $last->refresh()->mmsi);
        $this->getJson("/api/purchasing/shipments/{$shipment->id}")->assertJsonPath('schedule.arrival_on', '2026-12-20');
    }

    public function test_known_mmsis_narrow_the_feed_and_nothing_runs_when_off_or_without_ships(): void
    {
        [, $first, $last] = $this->shipmentWithLegs();
        $feed = $this->feed([]);
        $this->app->instance(AisFeed::class, $feed);
        $this->assertNull(app(ShipTracking::class)->poll(1), 'off');

        $this->enable();
        $first->forceFill(['mmsi' => '247000001'])->save();
        $last->forceFill(['mmsi' => '205000002'])->save();
        app(ShipTracking::class)->poll(1);
        $this->assertSame([['247000001', '205000002']], $feed->asked);

        Shipment::query()->update(['status' => Shipment::RECEIVED]);
        $this->assertNull(app(ShipTracking::class)->poll(1), 'no open shipment');
    }

    public function test_more_than_fifty_ships_are_followed_in_several_rounds(): void
    {
        $this->enable();
        $shipment = Shipment::query()->create(['number' => 'ZD-9002', 'status' => Shipment::UNDERWAY, 'transport_type' => 'container_40ft']);
        for ($index = 1; $index <= 120; $index++) {
            ShipmentLeg::query()->create(['shipment_id' => $shipment->id, 'position' => $index, 'vessel' => 'Schip '.$index, 'vessel_imo' => (string) (9000000 + $index), 'mmsi' => (string) (200000000 + $index)]);
        }
        $feed = $this->feed([]);
        $this->app->instance(AisFeed::class, $feed);

        app(ShipTracking::class)->poll(30);

        $this->assertSame([50, 50, 20], array_map('count', $feed->asked));
    }

    public function test_eta_without_a_year_and_unusable_messages(): void
    {
        $now = CarbonImmutable::parse('2026-12-20 00:00:00', 'UTC');
        $this->assertSame('2027-01-03 10:30', ShipTracking::eta(['Month' => 1, 'Day' => 3, 'Hour' => 10, 'Minute' => 30], $now)?->format('Y-m-d H:i'));
        $this->assertSame('2026-12-18 00:00', ShipTracking::eta(['Month' => 12, 'Day' => 18, 'Hour' => 24, 'Minute' => 60], $now)?->format('Y-m-d H:i'));
        $this->assertNull(ShipTracking::eta(['Month' => 0, 'Day' => 0, 'Hour' => 24, 'Minute' => 60], $now));
        $this->assertNull(ShipTracking::eta(['Month' => 2, 'Day' => 30, 'Hour' => 1, 'Minute' => 1], $now));
        $this->assertNull(ShipTracking::parse(['MessageType' => 'PositionReport'], $now));
        $this->assertNull(ShipTracking::parse($this->staticData(0, 247000001, 1, 1), $now));
    }

    public function test_saving_the_legs_keeps_what_ais_reported_for_a_vessel_that_stays(): void
    {
        [$shipment, $first] = $this->shipmentWithLegs();
        $first->forceFill(['mmsi' => '247000001', 'ais_destination' => 'ESALG'])->save();
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson("/api/purchasing/shipments/{$shipment->id}/legs", ['legs' => [['vessel' => 'MSC Anna', 'vessel_imo' => '9776418'], ['vessel' => 'Nieuw schip', 'vessel_imo' => '1234567']]])
            ->assertOk()->assertJsonPath('legs.0.ais_destination', 'ESALG')->assertJsonPath('legs.1.ais_destination', '');
        $this->assertSame('247000001', ShipmentLeg::query()->where('vessel_imo', '9776418')->value('mmsi'));
    }

    public function test_a_swapped_last_vessel_takes_its_ais_eta_off_the_shipment(): void
    {
        [$shipment, , $last] = $this->shipmentWithLegs();
        $last->forceFill(['ais_eta_at' => CarbonImmutable::parse('2026-12-16 10:00:00', 'UTC'), 'ais_seen_at' => CarbonImmutable::parse('2026-12-10 08:00:00', 'UTC')])->save();
        $shipment->forceFill(['ais_eta_on' => '2026-12-16', 'ais_seen_at' => CarbonImmutable::parse('2026-12-10 08:00:00', 'UTC')])->save();
        $this->actingAs(User::factory()->admin()->create());

        $this->putJson("/api/purchasing/shipments/{$shipment->id}/legs", ['legs' => [['vessel' => 'MSC Anna', 'vessel_imo' => '9776418'], ['vessel' => 'Ander schip', 'vessel_imo' => '7654321']]])->assertOk();

        $shipment->refresh();
        $this->assertNull($shipment->ais_eta_on);
        $this->assertNull($shipment->ais_seen_at);
    }

    public function test_the_eta_at_a_port_on_the_way_is_not_the_arrival_of_the_shipment(): void
    {
        $this->enable();
        [$shipment, , $last] = $this->shipmentWithLegs();
        $shipment->forceFill(['departure_on' => '2026-12-08', 'transit_days' => 32])->save();
        $this->actingAs(User::factory()->admin()->create());
        $now = CarbonImmutable::parse('2026-12-10 08:00:00', 'UTC');
        $this->app->instance(AisFeed::class, $this->feed([$this->staticData(9632105, 205000002, 12, 13, 'SGSIN')]));
        app(ShipTracking::class)->poll(1, $now);

        $this->assertSame('2026-12-13', $last->refresh()->ais_eta_at?->toDateString());
        $this->assertNull($shipment->refresh()->ais_eta_on);
        $this->assertSame('2027-01-09', $this->getJson("/api/purchasing/shipments/{$shipment->id}")->json('schedule.arrival_on'));

        // The new destination without an ETA yet: the ETA of Singapore does not become that of Rotterdam.
        $message = $this->staticData(9632105, 205000002, 0, 0);
        $this->app->instance(AisFeed::class, $this->feed([$message]));
        app(ShipTracking::class)->poll(1, $now->addDays(4));
        $this->assertNull($last->refresh()->ais_eta_at);
        $this->assertNull($shipment->refresh()->ais_eta_on);

        $this->app->instance(AisFeed::class, $this->feed([$this->staticData(9632105, 205000002, 1, 7, 'SGSIN>NL RTM')]));
        app(ShipTracking::class)->poll(1, $now->addDays(5));
        $this->assertSame('2027-01-07', $shipment->refresh()->ais_eta_on?->toDateString());
    }

    public function test_an_eta_before_the_departure_is_the_call_at_the_loading_port(): void
    {
        [$shipment] = $this->shipmentWithLegs();
        $shipment->forceFill(['departure_on' => '2026-12-20', 'transit_days' => 30, 'ais_eta_on' => '2026-12-18'])->save();
        $this->actingAs(User::factory()->admin()->create());
        $this->assertSame('2027-01-19', $this->getJson("/api/purchasing/shipments/{$shipment->id}")->json('schedule.arrival_on'));
    }

    public function test_a_destination_is_compared_with_the_port_by_name_or_code(): void
    {
        foreach ([['NLRTM', 'Rotterdam'], ['NL RTM', 'rotterdam'], ['CNSHA>NLRTM', 'Rotterdam'], ['ROTTERDAM', 'NLRTM'], ['RTM', 'Rotterdam'], ['MAASVLAKTE 2', 'Port of Rotterdam'], ['BEANR', 'Antwerpen'], ['GDANSK', 'Gdansk']] as [$destination, $port]) {
            $this->assertTrue(PortName::matches($destination, $port), "{$destination} - {$port}");
        }
        foreach ([['SGSIN', 'Rotterdam'], ['NLRTM>BEANR', 'Rotterdam'], ['', 'Rotterdam'], ['NLRTM', ''], ['DEHAM', 'Antwerpen']] as [$destination, $port]) {
            $this->assertFalse(PortName::matches($destination, $port), "{$destination} - {$port}");
        }
    }
}
