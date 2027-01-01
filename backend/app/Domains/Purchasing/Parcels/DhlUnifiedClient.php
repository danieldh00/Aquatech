<?php

namespace App\Domains\Purchasing\Parcels;

use App\Support\Tenancy\Tenancy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

/**
 * "Shipment Tracking - Unified" of DHL (Melding: TAK-0649) for DHL Express and the DHL parcels of other countries, with the free
 * key from Beheer > Koppelingen > Track & trace. A new key may ask 250 times a day and once per five seconds
 * (developer.dhl.com/api-reference/shipment-tracking), so this stays below that.
 */
final class DhlUnifiedClient implements CarrierClient
{
    public const string URL = 'https://api-eu.dhl.com/track/shipments';

    public const int PER_DAY = 240;

    /** DHL asks for this line wherever its tracking data is shown to a customer. */
    public const string CREDIT = 'Delivered by Deutsche Post DHL Group';

    /** DHL wants its tracking data gone this many days after the delivery. */
    public const int KEEP_DAYS = 30;

    /** A number that DHL does not know: enough to see whether it takes the key. */
    private const string TEST_NUMBER = '0000000000';

    private const array STATUSES = ['pre-transit' => Parcel::ANNOUNCED, 'transit' => Parcel::UNDERWAY, 'delivered' => Parcel::DELIVERED, 'failure' => Parcel::PROBLEM];

    public function __construct(private readonly DhlSettings $settings, private readonly Tenancy $tenancy) {}

    public function perRound(): int
    {
        return 20;
    }

    public function pause(): int
    {
        return 5;
    }

    public function interval(): int
    {
        return 110;
    }

    public function news(string $number): ?CarrierNews
    {
        $key = $this->settings->key();
        if ($key === '') {
            throw new CarrierError(CarrierError::KEY, 'Vul eerst de sleutel van DHL in.');
        }
        $counter = 'dhl-unified:'.$this->tenancy->id();
        if (RateLimiter::tooManyAttempts($counter, self::PER_DAY)) {
            throw new CarrierError(CarrierError::LIMIT, 'Het aantal vragen aan DHL voor vandaag is op.');
        }
        RateLimiter::hit($counter, 86400);
        try {
            $response = Http::withHeaders(['DHL-API-Key' => $key])->acceptJson()->withoutRedirecting()->timeout(10)->get(self::URL, ['trackingNumber' => $number]);
        } catch (ConnectionException) {
            throw new CarrierError(CarrierError::DOWN, 'DHL is niet bereikbaar. Probeer het later opnieuw.');
        }
        if (in_array($response->status(), [400, 404], true)) {
            return null;
        }
        if (in_array($response->status(), [401, 403], true)) {
            throw new CarrierError(CarrierError::KEY, 'DHL weigert de sleutel. Kijk of je hem goed hebt overgenomen en of DHL de aanvraag heeft goedgekeurd.');
        }
        if ($response->status() === 429) {
            throw new CarrierError(CarrierError::LIMIT, 'DHL neemt nu geen vragen meer aan. Probeer het later opnieuw.');
        }
        $shipments = $response->json('shipments');
        if (! $response->successful() || ! is_array($shipments)) {
            throw new CarrierError(CarrierError::DOWN, 'DHL gaf een fout (status '.$response->status().').');
        }

        return is_array($shipments[0] ?? null) ? self::read($shipments[0]) : null;
    }

    /**
     * Whether DHL takes the key.
     *
     * @throws CarrierError
     */
    public function check(): void
    {
        $this->news(self::TEST_NUMBER);
    }

    /** @param  array<array-key, mixed>  $shipment */
    public static function read(array $shipment): CarrierNews
    {
        $latest = is_array($shipment['status'] ?? null) ? $shipment['status'] : [];
        $code = is_string($latest['statusCode'] ?? null) ? $latest['statusCode'] : '';
        $status = self::STATUSES[$code] ?? '';
        $words = (is_string($latest['status'] ?? null) ? $latest['status'] : '').' '.(is_string($latest['description'] ?? null) ? $latest['description'] : '');
        if ($status === Parcel::UNDERWAY && preg_match('/out for delivery|with (?:the )?delivery courier|loaded onto the delivery vehicle/i', $words) === 1) {
            $status = Parcel::OUT_FOR_DELIVERY;
        }
        $moved = in_array($status, [Parcel::UNDERWAY, Parcel::OUT_FOR_DELIVERY, Parcel::DELIVERED], true);
        if (! in_array($status, [Parcel::ANNOUNCED, Parcel::UNDERWAY, Parcel::OUT_FOR_DELIVERY], true)) {
            // A problem or a delivery: an earlier estimate no longer says anything.
            return new CarrierNews($status, $code, $moved);
        }
        $frame = is_array($shipment['estimatedDeliveryTimeFrame'] ?? null) ? $shipment['estimatedDeliveryTimeFrame'] : [];
        [$day, $from, $to] = CarrierNews::window($frame['estimatedFrom'] ?? null, $frame['estimatedThrough'] ?? null);
        $day ??= CarrierNews::window($shipment['estimatedTimeOfDelivery'] ?? null, null)[0];

        // Only the code: the words of DHL can hold the name of who signed.
        return new CarrierNews($status, $code, $moved, $day, $from, $to);
    }
}
