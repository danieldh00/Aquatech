<?php

namespace App\Domains\Purchasing;

use App\Domains\Purchasing\Shipments\Shipment;
use App\Domains\Purchasing\Shipments\ShipmentSchedule;
use App\Domains\Settings\Settings;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Aandacht nodig" and "Recent vastgelegd" on the start screen of the mobile app (Melding: TAK-0036, screen proposal 1).
 * Attention: the free time of a container runs out within the setting `pwaAttentionDays` (or ran out), a shipment or
 * order is late (expected arrival passed, or ready date passed while not shipped), and an order placed that many days
 * ago that the supplier never confirmed. Recent: the last conversations and photos in the logbooks. Read only, no amounts.
 */
final class PurchasingAttention
{
    private const int LIMIT = 20;

    private const int RECENT = 8;

    public function __construct(private readonly ShipmentSchedule $schedule, private readonly Settings $settings) {}

    /**
     * Days of warning for free time and of silence before an unconfirmed order needs attention (Beheer > Instellingen).
     */
    private function days(): int
    {
        return $this->settings->int('pwaAttentionDays');
    }

    /**
     * @return list<array{kind: string, title: string, meta: string, order_id: string|null, shipment_id: string|null, sort: string}>
     */
    public function attention(?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now('Europe/Amsterdam')->startOfDay();
        $items = [...$this->freeTime($today), ...$this->lateOrders($today), ...$this->unconfirmed($today)];
        usort($items, static fn (array $left, array $right): int => strcmp($left['sort'], $right['sort']));

        return array_slice($items, 0, self::LIMIT);
    }

    /**
     * The last conversations and photos in the logbooks of orders and suppliers, newest first.
     *
     * @return list<array{id: string, kind: string, topic: string, channel: string, body: string, occurred_at: string, by: string, supplier: string, order_id: string|null, order_number: string}>
     */
    public function recent(): array
    {
        $events = PurchaseOrderEvent::query()
            ->select(['id', 'supplier_id', 'purchase_order_id', 'kind', 'topic', 'channel', 'body', 'occurred_at', 'created_by'])
            ->whereIn('kind', [PurchaseOrderEvent::CONVERSATION, PurchaseOrderEvent::PHOTO])
            ->orderByDesc('occurred_at')->orderByDesc('id')
            ->limit(self::RECENT)->get();
        $supplierIds = $events->pluck('supplier_id')->unique()->values()->all();
        $orderIds = $events->pluck('purchase_order_id')->filter(fn (mixed $id): bool => is_string($id))->unique()->values()->all();
        $userIds = $events->pluck('created_by')->filter(fn (mixed $id): bool => is_string($id))->unique()->values()->all();
        /** @var array<string, string> $suppliers */
        $suppliers = $supplierIds === [] ? [] : Supplier::query()->whereIn('id', $supplierIds)->pluck('name', 'id')->all();
        /** @var array<string, string> $orders */
        $orders = $orderIds === [] ? [] : PurchaseOrder::query()->whereIn('id', $orderIds)->pluck('number', 'id')->all();
        /** @var array<string, string> $names */
        $names = $userIds === [] ? [] : User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();

        return array_values($events->map(fn (PurchaseOrderEvent $event): array => [
            'id' => $event->id,
            'kind' => $event->kind,
            'topic' => $event->topic,
            'channel' => $event->channel,
            'body' => mb_substr($event->body, 0, 160),
            'occurred_at' => $event->occurred_at->toIso8601String(),
            'by' => $event->created_by === null ? '' : ($names[$event->created_by] ?? ''),
            'supplier' => $suppliers[$event->supplier_id] ?? '',
            'order_id' => $event->purchase_order_id,
            'order_number' => $event->purchase_order_id === null ? '' : ($orders[$event->purchase_order_id] ?? ''),
        ])->all());
    }

    /**
     * Open containers whose free time (last day to collect without costs) is within `pwaAttentionDays` or past.
     *
     * @return list<array{kind: string, title: string, meta: string, order_id: string|null, shipment_id: string|null, sort: string}>
     */
    private function freeTime(CarbonImmutable $today): array
    {
        $items = [];
        $shipments = Shipment::query()->whereIn('status', [Shipment::UNDERWAY, Shipment::ARRIVED])->whereNotNull('free_time_days')
            ->orderByRaw('COALESCE(arrival_on, ais_eta_on, eta_on) NULLS LAST')->orderBy('number')->limit(200)
            ->get(['id', 'number', 'container_number', 'status', 'ready_on', 'production_start_on', 'departure_on', 'eta_on', 'ais_eta_on', 'arrival_on', 'production_days', 'handling_days', 'transit_days', 'free_time_days']);
        foreach ($shipments as $shipment) {
            $dates = $this->schedule->dates($shipment, $today);
            $days = $dates['days_until_pickup_deadline'];
            if ($days === null || $days > $this->days() || $dates['pickup_deadline_on'] === null) {
                continue;
            }
            $label = $shipment->container_number !== '' ? 'Container '.$shipment->container_number : 'Zending '.$shipment->number;
            $items[] = [
                'kind' => 'free_time',
                'title' => $days < 0 ? 'Free time verlopen' : ($days === 0 ? 'Free time verloopt vandaag' : 'Free time verloopt over '.$days.' '.($days === 1 ? 'dag' : 'dagen')),
                'meta' => $label.' · '.$shipment->number.' · tot '.self::day($dates['pickup_deadline_on']),
                'order_id' => null,
                'shipment_id' => $shipment->id,
                'sort' => '0'.$dates['pickup_deadline_on'],
            ];
        }

        return $items;
    }

    /**
     * Placed orders past their expected arrival, or past their ready date while not shipped.
     *
     * @return list<array{kind: string, title: string, meta: string, order_id: string|null, shipment_id: string|null, sort: string}>
     */
    private function lateOrders(CarbonImmutable $today): array
    {
        $day = $today->toDateString();
        $orders = $this->placed()
            ->where(fn ($late) => $late->where('expected_on', '<', $day)
                ->orWhere(fn ($ready) => $ready->where('ready_on', '<', $day)->whereNull('shipped_on')))
            ->orderByRaw('CASE WHEN expected_on < ? THEN expected_on ELSE ready_on END', [$day])->limit(self::LIMIT)
            ->get(['id', 'number', 'supplier_id', 'expected_on', 'ready_on', 'shipped_on']);
        $suppliers = $this->supplierNames($orders->pluck('supplier_id')->all());

        return array_values($orders->map(function (PurchaseOrder $order) use ($day, $suppliers): array {
            $expected = $order->expected_on?->toDateString();
            $arrivalLate = $expected !== null && $expected < $day;
            // The query only returns orders where one of the two dates was missed, so the fallback never shows.
            $missed = $arrivalLate ? $expected : ($order->ready_on?->toDateString() ?? $day);
            $when = $arrivalLate ? 'verwacht '.self::day($missed) : 'gereed '.self::day($missed).', nog niet verzonden';

            return [
                'kind' => 'late',
                'title' => $arrivalLate ? 'Levering te laat' : 'Zending te laat',
                'meta' => $order->number.' · '.($suppliers[$order->supplier_id] ?? '').' · '.$when,
                'order_id' => $order->id,
                'shipment_id' => null,
                'sort' => '1'.$missed,
            ];
        })->all());
    }

    /**
     * Orders placed `pwaAttentionDays` or more ago that have no confirmed date.
     *
     * @return list<array{kind: string, title: string, meta: string, order_id: string|null, shipment_id: string|null, sort: string}>
     */
    private function unconfirmed(CarbonImmutable $today): array
    {
        $orders = $this->placed()->whereNull('confirmed_on')->whereNull('milestone')
            ->where('ordered_at', '<=', $today->subDays($this->days())->endOfDay()->utc())
            ->orderBy('ordered_at')->limit(self::LIMIT)
            ->get(['id', 'number', 'supplier_id', 'ordered_at']);
        $suppliers = $this->supplierNames($orders->pluck('supplier_id')->all());

        return array_values($orders->map(function (PurchaseOrder $order) use ($today, $suppliers): array {
            $ordered = $order->ordered_at?->setTimezone('Europe/Amsterdam')->startOfDay();
            $days = $ordered === null ? 0 : (int) $ordered->diffInDays($today);

            return [
                'kind' => 'not_confirmed',
                'title' => 'Leverdatum nog niet bevestigd',
                'meta' => $order->number.' · '.($suppliers[$order->supplier_id] ?? '').' · besteld '.self::day($ordered?->toDateString()).' · '.$days.' dagen geen reactie',
                'order_id' => $order->id,
                'shipment_id' => null,
                'sort' => '2'.($ordered?->toDateString() ?? ''),
            ];
        })->all());
    }

    /**
     * Placed orders that still come to our warehouse.
     *
     * @return Builder<PurchaseOrder>
     */
    private function placed(): Builder
    {
        return PurchaseOrder::query()->whereIn('status', [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED])
            ->where(fn ($match) => $match->whereNull('web_order_id')->orWhere('delivery_kind', PurchaseOrder::TO_WAREHOUSE));
    }

    /**
     * @param  array<mixed>  $ids
     * @return array<string, string>
     */
    private function supplierNames(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, is_string(...))));

        /** @var array<string, string> */
        return $ids === [] ? [] : Supplier::query()->whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    /** "18-12" from "2026-12-18"; empty without a date. */
    private static function day(?string $date): string
    {
        return $date === null ? '' : substr($date, 8, 2).'-'.substr($date, 5, 2);
    }
}
