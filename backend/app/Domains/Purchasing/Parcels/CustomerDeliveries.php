<?php

namespace App\Domains\Purchasing\Parcels;

use App\Domains\Purchasing\CustomerOrders\CustomerOrderSource;
use App\Domains\Purchasing\DeliveryLocations\DeliveryLocation;
use App\Domains\Purchasing\PurchaseOrder;
use Carbon\CarbonImmutable;

/**
 * What the customer may know about the supplier deliveries of an order (Melding: TAK-0649): how far it is, which articles
 * and when. This is the filter: number, link, places, supplier, our own location and the reason of a problem stop here, and so does the carrier, except the line DHL asks for (`credit`).
 *
 * The address of the purchase order decides the steps:
 * - the delivery address of the customer order: Besteld, Onderweg, Bezorgd;
 * - one of our own locations: Besteld, Onderweg, Binnen bij Aquatech, and then our own shipment. What the carrier calls
 *   delivered is then only "Binnen bij Aquatech", and the customer waits the extra working days of that location;
 * - any other address: Besteld, Onderweg, Bezorgd, where only staff can say that it reached the customer.
 *
 * @phpstan-type Own array{ordered: list<string>, sent: list<string>, delivered_at: CarbonImmutable|null}
 * @phpstan-type Steps array{steps: list<string>, reached: int, expected_on: string|null, window: string, today: bool, sent: bool, pickup: bool, articles: list<string>}
 * @phpstan-type CustomerDelivery array{steps: list<string>, reached: int, expected_on: string|null, window: string, today: bool, sent: bool, pickup: bool, credit: string, articles: list<string>}
 */
final class CustomerDeliveries
{
    public function __construct(private readonly CustomerOrderSource $orders) {}

    /**
     * @param  Own  $own  the articles of the order, and our own shipments of it: the articles that left completely, and when everything was delivered
     * @return list<CustomerDelivery>
     */
    public function of(string $webOrderId, array $own): array
    {
        $purchases = PurchaseOrder::query()->where('web_order_id', $webOrderId)->whereIn('status', [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED, PurchaseOrder::RECEIVED])
            ->with(['parcels', 'lines'])->orderBy('created_at')->orderBy('number')->get();
        $order = $purchases->isEmpty() ? null : $this->orders->find($webOrderId);
        if ($order === null || $order['cancelled']) {
            return [];
        }
        $extraDays = [];
        foreach (DeliveryLocation::query()->select(['id', 'extra_work_days'])->whereIn('id', $purchases->pluck('delivery_location_id')->filter()->all())->get() as $location) {
            $extraDays[$location->id] = $location->extra_work_days;
        }
        $deliveries = [];
        foreach ($purchases as $purchase) {
            $credit = ['credit' => self::credit($purchase)];
            $direct = ! $order['pickup'] && $purchase->delivery_to !== null && self::sameAddress($purchase->delivery_to, $order['address']);
            $deliveries[] = match (true) {
                $direct => self::direct($purchase) + $credit,
                $purchase->toWarehouse() => self::viaUs($purchase, $extraDays[$purchase->delivery_location_id ?? ''] ?? 0, $order['pickup'], $own) + $credit,
                default => self::elsewhere($purchase, $order['pickup']) + $credit,
            };
        }

        return $deliveries;
    }

    /**
     * @return Steps
     */
    private static function direct(PurchaseOrder $purchase): array
    {
        $done = $purchase->status === PurchaseOrder::RECEIVED || self::allArrived($purchase);
        $waiting = $purchase->parcels->reject(static fn (Parcel $parcel): bool => $parcel->arrived());
        $single = $waiting->count() === 1 ? $waiting->first() : null;
        $expected = $done ? null : self::arrival($purchase);

        return [
            'steps' => ['Besteld', 'Onderweg', 'Bezorgd'],
            'reached' => $done ? 3 : (self::underway($purchase) ? 2 : 1),
            'expected_on' => self::ahead($expected),
            // A time only when the carrier of the one parcel that is left gives it for the day that is shown.
            'window' => $single !== null && $single->manual_expected_on === null && $single->expected_from !== '' && self::ahead($expected) !== null ? 'tussen '.$single->expected_from.' en '.$single->expected_to : '',
            'today' => ! $done && $waiting->isNotEmpty() && $waiting->every(static fn (Parcel $parcel): bool => $parcel->manual_status === null && $parcel->status === Parcel::OUT_FOR_DELIVERY
                && $parcel->status_at?->setTimezone('Europe/Amsterdam')->isSameDay(CarbonImmutable::now('Europe/Amsterdam')) === true),
            'sent' => false, 'pickup' => false, 'articles' => self::articles($purchase),
        ];
    }

    /**
     * @param  Own  $own
     * @return Steps
     */
    private static function viaUs(PurchaseOrder $purchase, int $extraDays, bool $pickup, array $own): array
    {
        $received = $purchase->status === PurchaseOrder::RECEIVED;
        $here = $received || self::allArrived($purchase);
        $arrivedAt = ! $here ? null : ($received && $purchase->closed_at !== null ? $purchase->closed_at : $purchase->parcels->map(static fn (Parcel $parcel): ?CarbonImmutable => $parcel->arrivedAt())->filter()->max());
        $articles = self::articles($purchase);
        // Staff may have put something for our own stock on the same purchase order; that never goes to the customer.
        $mine = array_intersect($articles, $own['ordered']);
        $sent = $here && $mine !== [] && array_diff($mine, $own['sent']) === [];
        // An own delivery from before the goods were here was about other articles of the order.
        $delivered = $sent && $own['delivered_at'] !== null && ($arrivedAt === null || $own['delivered_at']->greaterThanOrEqualTo($arrivedAt));
        $last = $pickup ? $sent : $delivered;
        $arrival = $here ? $arrivedAt?->setTimezone('Europe/Amsterdam')->startOfDay() : self::arrival($purchase);

        return [
            'steps' => ['Besteld', 'Onderweg', 'Binnen bij Aquatech', $pickup ? 'Klaar om op te halen' : 'Bezorgd'],
            'reached' => $last ? 4 : ($here ? 3 : (self::underway($purchase) ? 2 : 1)),
            // An arrival that is already past while nothing came in says nothing, also not with extra days on top.
            'expected_on' => $last || $arrival === null || (! $here && self::ahead($arrival) === null) ? null : self::ahead($extraDays === 0 ? $arrival : $arrival->addWeekdays($extraDays)),
            'window' => '', 'today' => false, 'sent' => $sent && ! $last, 'pickup' => $pickup, 'articles' => $articles,
        ];
    }

    /**
     * @return Steps
     */
    private static function elsewhere(PurchaseOrder $purchase, bool $pickup): array
    {
        $parcels = $purchase->parcels;
        $done = $purchase->status === PurchaseOrder::RECEIVED || (self::allArrived($purchase) && $parcels->every(static fn (Parcel $parcel): bool => $parcel->manual_status === Parcel::DELIVERED));
        // When it reaches that address is not when it reaches the customer: only a date set by hand is shown.
        $byHand = $parcels->isNotEmpty() && $parcels->every(static fn (Parcel $parcel): bool => $parcel->manual_expected_on !== null);

        return [
            'steps' => ['Besteld', 'Onderweg', $pickup ? 'Klaar om op te halen' : 'Bezorgd'],
            'reached' => $done ? 3 : (self::underway($purchase) ? 2 : 1),
            'expected_on' => $done || ! $byHand ? null : self::ahead(self::arrival($purchase)),
            'window' => '', 'today' => false, 'sent' => false, 'pickup' => $pickup, 'articles' => self::articles($purchase),
        ];
    }

    /**
     * The line DHL asks for wherever its tracking data is shown to a customer. Only for data of the service with the key; what
     * staff set by hand, and the other carriers, need none.
     */
    private static function credit(PurchaseOrder $purchase): string
    {
        return $purchase->parcels->contains(static fn (Parcel $parcel): bool => $parcel->status !== '' && $parcel->manual_status === null && Carriers::api($parcel->carrier) === Carriers::DHL_UNIFIED) ? DhlUnifiedClient::CREDIT : '';
    }

    /** Every parcel arrived. After a partial receipt more is still to come, so then the parcels so far do not tell. */
    private static function allArrived(PurchaseOrder $purchase): bool
    {
        return $purchase->status !== PurchaseOrder::PARTLY_RECEIVED && $purchase->parcels->isNotEmpty() && $purchase->parcels->every(static fn (Parcel $parcel): bool => $parcel->arrived());
    }

    private static function underway(PurchaseOrder $purchase): bool
    {
        return $purchase->status === PurchaseOrder::PARTLY_RECEIVED || $purchase->parcels->contains(static fn (Parcel $parcel): bool => $parcel->underway());
    }

    /** The day the last parcel arrives; null as soon as one parcel has no date or has a problem. */
    private static function arrival(PurchaseOrder $purchase): ?CarbonImmutable
    {
        if ($purchase->parcels->isEmpty()) {
            return $purchase->expected_on;
        }
        $last = null;
        foreach ($purchase->parcels as $parcel) {
            if ($parcel->arrived()) {
                continue;
            }
            $day = $parcel->manual_expected_on ?? ($parcel->problem() ? null : ($parcel->expected_on ?? $purchase->expected_on));
            if ($day === null) {
                return null;
            }
            $last = $last === null || $day->greaterThan($last) ? $day : $last;
        }

        return $last;
    }

    /** A day from today on; a day that has passed is no promise any more. */
    private static function ahead(?CarbonImmutable $day): ?string
    {
        $text = $day?->toDateString();

        return $text !== null && $text >= CarbonImmutable::now('Europe/Amsterdam')->toDateString() ? $text : null;
    }

    /**
     * @return list<string>
     */
    private static function articles(PurchaseOrder $purchase): array
    {
        $ids = [];
        foreach ($purchase->lines as $line) {
            $ids[$line->article_id] = $line->article_id;
        }

        return array_values($ids);
    }

    /**
     * The same house: street with number, postcode (or the city without one) and country, whatever the capitals and spaces.
     *
     * @param  array{street: string, postcode: string, city: string, country: string, name?: string, contact?: string}  $left
     * @param  array{street: string, postcode: string, city: string, country: string, name?: string}  $right
     */
    public static function sameAddress(array $left, array $right): bool
    {
        $plain = static fn (string $text): string => (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($text));
        $place = $plain($left['postcode']) !== '' && $plain($right['postcode']) !== '' ? 'postcode' : 'city';

        return $plain($left['street']) !== '' && $plain($left['street']) === $plain($right['street']) && $plain($left[$place]) === $plain($right[$place]) && $plain($left['country']) === $plain($right['country']);
    }
}
