<?php

namespace App\Domains\Purchasing\Shipments\Ais;

use App\Domains\Purchasing\Shipments\Shipment;
use App\Domains\Purchasing\Shipments\ShipmentLeg;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Follows the vessels of open shipments with the free aisstream.io feed (Melding: TAK-0088, TAK-0033). A leg is
 * matched on the IMO number of its vessel; the ship's static data gives the MMSI (kept, so the next round can ask for
 * exactly these ships), the ETA and the destination. The ETA of the LAST leg becomes the AIS ETA of the shipment,
 * which the schedule uses below a date entered by hand; an earlier leg only keeps its data for the screen. AIS reports
 * the ETA at the NEXT port, so it only counts when the ship is heading for the discharge port (`PortName`, Melding:
 * TAK-0532); until then the planned transit time stands. Where the
 * feed has no coverage nothing arrives, so the last known ETA stays: this class never clears an ETA.
 */
final class ShipTracking
{
    /** Ship static data older than this many days in the past is not read as an ETA (the year is not in the message). */
    private const int ETA_LOOKBACK_DAYS = 60;

    public function __construct(private readonly AisSettings $settings, private readonly AisFeed $feed) {}

    /**
     * One round: listens for the vessels of open shipments and stores what was reported. Returns the number of legs updated,
     * or null when tracking is off or nothing needs following.
     *
     * @return array{updated: int, error: string|null}|null
     */
    public function poll(int $seconds = 480, ?CarbonImmutable $now = null): ?array
    {
        if (! $this->settings->ready()) {
            return null;
        }
        $legs = $this->trackedLegs();
        if ($legs === []) {
            return null;
        }
        $now ??= CarbonImmutable::now();
        $byImo = [];
        foreach ($legs as $leg) {
            $byImo[$leg->vessel_imo][] = $leg;
        }
        $mmsis = [];
        foreach ($legs as $leg) {
            if ($leg->mmsi === null || $leg->mmsi === '') {
                // One unknown MMSI means listening to every ship until it passes by.
                $mmsis = [];
                break;
            }
            $mmsis[] = $leg->mmsi;
        }
        $seen = [];
        $updated = 0;
        $error = null;
        $onMessage = function (array $message) use ($byImo, $now, &$seen, &$updated): bool {
            $typed = [];
            foreach ($message as $key => $value) {
                $typed[(string) $key] = $value;
            }
            $static = self::parse($typed, $now);
            if ($static === null || ! isset($byImo[$static['imo']])) {
                return false;
            }
            $seen[$static['imo']] = true;
            foreach ($byImo[$static['imo']] as $leg) {
                $this->store($leg, $static, $now);
                $updated++;
            }

            return count($seen) >= count($byImo);
        };
        // The feed accepts a limited number of ships per subscription: more ships take several rounds that share the time.
        $rounds = $mmsis === [] ? [[]] : array_chunk(array_values(array_unique($mmsis)), WebSocketAisFeed::MAX_MMSIS);
        $share = max(1, intdiv($seconds, count($rounds)));
        foreach ($rounds as $round) {
            $error = $this->feed->listen($this->settings->apiKey(), $round, $share, $onMessage) ?? $error;
            if (count($seen) >= count($byImo)) {
                break;
            }
        }
        if ($updated > 0) {
            $this->updateShipments(array_values(array_unique(array_map(static fn (ShipmentLeg $leg): string => $leg->shipment_id, $legs))));
        }

        return ['updated' => $updated, 'error' => $error];
    }

    /**
     * The ship static data of a feed message: IMO, MMSI, destination and the ETA as a moment (null when the ship does not
     * report one). Null for any other message or a message without a usable IMO number.
     *
     * @param  array<string, mixed>  $message
     * @return array{imo: string, mmsi: string, destination: string, eta: CarbonImmutable|null}|null
     */
    public static function parse(array $message, CarbonImmutable $now): ?array
    {
        if (($message['MessageType'] ?? null) !== 'ShipStaticData') {
            return null;
        }
        $inner = $message['Message'] ?? null;
        $body = is_array($inner) ? ($inner['ShipStaticData'] ?? null) : null;
        if (! is_array($body)) {
            return null;
        }
        $meta = $message['MetaData'] ?? null;
        $imo = $body['ImoNumber'] ?? null;
        $mmsi = $body['UserID'] ?? (is_array($meta) ? ($meta['MMSI'] ?? null) : null);
        if (! is_int($imo) || $imo <= 0 || ! is_int($mmsi)) {
            return null;
        }
        $destination = is_string($body['Destination'] ?? null) ? mb_substr(trim($body['Destination']), 0, 40) : '';

        return ['imo' => (string) $imo, 'mmsi' => (string) $mmsi, 'destination' => $destination, 'eta' => self::eta($body['Eta'] ?? null, $now)];
    }

    /**
     * The ETA of AIS as a date and time (UTC). AIS has month, day, hour and minute but no year: the next such moment
     * that is not older than ETA_LOOKBACK_DAYS. Month 0, day 0, hour 24 and minute 60 mean "not available".
     */
    public static function eta(mixed $eta, CarbonImmutable $now): ?CarbonImmutable
    {
        if (! is_array($eta)) {
            return null;
        }
        $month = $eta['Month'] ?? 0;
        $day = $eta['Day'] ?? 0;
        $hour = $eta['Hour'] ?? 24;
        $minute = $eta['Minute'] ?? 60;
        if (! is_int($month) || ! is_int($day) || ! is_int($hour) || ! is_int($minute) || $month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }
        $hour = $hour >= 0 && $hour <= 23 ? $hour : 0;
        $minute = $minute >= 0 && $minute <= 59 ? $minute : 0;
        $oldest = $now->subDays(self::ETA_LOOKBACK_DAYS);
        foreach ([$now->year - 1, $now->year, $now->year + 1] as $year) {
            if (! checkdate($month, $day, $year)) {
                continue;
            }
            $moment = CarbonImmutable::create($year, $month, $day, $hour, $minute, 0, 'UTC');
            if ($moment !== null && $moment->greaterThanOrEqualTo($oldest)) {
                return $moment;
            }
        }

        return null;
    }

    /**
     * The legs to follow: a vessel IMO on a shipment that is still on its way and has no actual arrival yet.
     *
     * @return list<ShipmentLeg>
     */
    private function trackedLegs(): array
    {
        $open = Shipment::query()->select('id')->whereIn('status', Shipment::OPEN_STATUSES)->whereNull('arrival_on');

        $legs = [];
        foreach (ShipmentLeg::query()->where('vessel_imo', '!=', '')->whereIn('shipment_id', $open)->orderBy('shipment_id')->orderBy('position')->get() as $leg) {
            $legs[] = $leg;
        }

        return $legs;
    }

    /**
     * Stores what the feed reported on a leg. A ship that reports no ETA keeps the last known one.
     *
     * @param  array{imo: string, mmsi: string, destination: string, eta: CarbonImmutable|null}  $static
     */
    private function store(ShipmentLeg $leg, array $static, CarbonImmutable $now): void
    {
        $values = ['mmsi' => $static['mmsi'], 'ais_seen_at' => $now, 'ais_destination' => $static['destination']];
        if ($static['eta'] !== null) {
            $values['ais_eta_at'] = $static['eta'];
        } elseif ($static['destination'] !== $leg->ais_destination) {
            // The ETA we had belongs to the previous destination.
            $values['ais_eta_at'] = null;
        }
        ShipmentLeg::query()->whereKey($leg->id)->update($values);
    }

    /**
     * Puts the AIS ETA of the last leg on each shipment (as a date in Amsterdam) when that ship is heading for the
     * discharge port. The ETA already there stays when the last leg has none yet or first calls at another port.
     *
     * @param  list<string>  $shipmentIds
     */
    private function updateShipments(array $shipmentIds): void
    {
        DB::transaction(function () use ($shipmentIds): void {
            $ports = Shipment::query()->whereIn('id', $shipmentIds)->get(['id', 'discharge_port'])->mapWithKeys(static fn (Shipment $shipment): array => [$shipment->id => $shipment->discharge_port])->all();
            foreach ($shipmentIds as $shipmentId) {
                $legs = ShipmentLeg::query()->where('shipment_id', $shipmentId)->where('vessel_imo', '!=', '')->orderByDesc('position')->get();
                $last = $legs->first();
                if ($last === null || $last->ais_seen_at === null) {
                    continue;
                }
                $values = ['ais_seen_at' => $last->ais_seen_at];
                $port = $last->discharge_port !== '' ? $last->discharge_port : $ports[$shipmentId] ?? '';
                if ($last->ais_eta_at !== null && PortName::matches($last->ais_destination, $port)) {
                    $values['ais_eta_on'] = $last->ais_eta_at->setTimezone('Europe/Amsterdam')->toDateString();
                }
                Shipment::query()->whereKey($shipmentId)->update($values);
            }
        });
    }
}
