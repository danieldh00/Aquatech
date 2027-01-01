<?php

namespace App\Domains\Purchasing\Parcels;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Track & trace of DHL eCommerce in the Netherlands (Melding: TAK-0649), as its API guide describes it
 * (api-gw.dhlparcel.nl/docs/guide, chapter Track and Trace): with the number alone and without a key. Without the postcode
 * the answer holds no name, address or signature.
 */
final class DhlEcommerceClient implements CarrierClient
{
    public const string URL = 'https://api-gw.dhlparcel.nl/track-trace';

    private const array STATUSES = [
        'DATA_RECEIVED' => Parcel::ANNOUNCED, 'CUSTOMS' => Parcel::UNDERWAY, 'UNDERWAY' => Parcel::UNDERWAY, 'IN_DELIVERY' => Parcel::OUT_FOR_DELIVERY, 'DELIVERED' => Parcel::DELIVERED,
        'PROBLEM' => Parcel::PROBLEM, 'INTERVENTION' => Parcel::PROBLEM, 'EXCEPTION' => Parcel::PROBLEM,
    ];

    /** Categories that prove the parcel left the sender. */
    private const array MOVED = ['CUSTOMS', 'UNDERWAY', 'IN_DELIVERY', 'DELIVERED'];

    public function perRound(): int
    {
        return 150;
    }

    public function pause(): int
    {
        return 1;
    }

    public function interval(): int
    {
        return 50;
    }

    public function news(string $number): ?CarrierNews
    {
        try {
            $response = Http::acceptJson()->withoutRedirecting()->timeout(10)->get(self::URL, ['key' => $number]);
        } catch (ConnectionException) {
            throw new CarrierError(CarrierError::DOWN, 'DHL is niet bereikbaar.');
        }
        if (in_array($response->status(), [400, 404], true)) {
            return null;
        }
        if ($response->status() === 429) {
            throw new CarrierError(CarrierError::LIMIT, 'DHL neemt nu geen vragen meer aan.');
        }
        $json = $response->json();
        if (! $response->successful() || ! is_array($json)) {
            throw new CarrierError(CarrierError::DOWN, 'DHL gaf een fout (status '.$response->status().').');
        }
        $shipment = array_is_list($json) ? ($json[0] ?? null) : $json;

        return is_array($shipment) ? self::read($shipment) : null;
    }

    /**
     * The newest event tells the status; a planned time counts until a problem comes after it.
     *
     * @param  array<array-key, mixed>  $shipment
     */
    public static function read(array $shipment): CarrierNews
    {
        $events = [];
        foreach (is_array($shipment['events'] ?? null) ? $shipment['events'] : [] as $event) {
            $time = is_array($event) && is_string($event['timestamp'] ?? null) ? strtotime($event['timestamp']) : false;
            if (is_array($event) && $time !== false) {
                $events[] = ['time' => $time, 'category' => self::text($event, 'category'), 'code' => self::text($event, 'status'), 'planned' => self::text($event, 'plannedDeliveryTimeframe')];
            }
        }
        usort($events, static fn (array $left, array $right): int => $left['time'] <=> $right['time']);
        $status = '';
        $detail = '';
        $planned = '';
        $moved = false;
        foreach ($events as $event) {
            $moved = $moved || in_array($event['category'], self::MOVED, true);
            $known = self::STATUSES[$event['category']] ?? '';
            if ($known === '') {
                // LEG only says that the shipment exists, UNKNOWN says nothing.
                continue;
            }
            // The data can arrive after the parcel was scanned already.
            $status = $known === Parcel::ANNOUNCED && $moved ? $status : $known;
            $detail = $event['code'];
            if ($known === Parcel::PROBLEM) {
                $planned = '';
            } elseif ($event['planned'] !== '') {
                $planned = $event['planned'];
            }
        }
        if (self::text($shipment, 'deliveredAt') !== '') {
            $status = Parcel::DELIVERED;
        } elseif ($status === Parcel::DELIVERED && preg_match('/SHOP|SERVICE_?POINT/', $detail) === 1) {
            $status = Parcel::AT_PICKUP_POINT;
        } elseif ($status === '' && $events !== []) {
            $status = Parcel::ANNOUNCED;
        }
        if ($status === Parcel::DELIVERED) {
            return new CarrierNews($status, $detail, true);
        }
        [$day, $from, $to] = CarrierNews::window(...[...explode('/', $planned, 2), null]);

        return new CarrierNews($status, $detail, $moved, $day, $from, $to);
    }

    /** @param  array<array-key, mixed>  $values */
    private static function text(array $values, string $key): string
    {
        return is_string($values[$key] ?? null) ? $values[$key] : '';
    }
}
