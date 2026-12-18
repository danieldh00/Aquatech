<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderEvent;
use App\Domains\Purchasing\PurchaseOrderPhoto;
use App\Domains\Purchasing\PurchaseOrderTimeline;
use App\Domains\Suppliers\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * The dates, milestone and logbook of a purchase order, and the logbook of a supplier, as the API gives them
 * (Melding: TAK-0036). Newest line first; a logbook shows at most the last 200 lines. A photo line carries the id of
 * its photo; a line of the supplier logbook also names its order (or none: a conversation on the supplier only).
 */
final class TimelineData
{
    private const int LIMIT = 200;

    private const array COLUMNS = ['id', 'purchase_order_id', 'kind', 'topic', 'channel', 'body', 'changes', 'occurred_at', 'created_by'];

    /**
     * @return array{order_id: string, status: string, milestone: string|null, dates: array<string, string|null>, events: list<array<string, mixed>>}
     */
    public function of(PurchaseOrder $order): array
    {
        $events = PurchaseOrderEvent::query()
            ->select(self::COLUMNS)
            ->where('purchase_order_id', $order->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();

        return [
            'order_id' => $order->id,
            'status' => $order->status,
            'milestone' => $order->milestone,
            'dates' => PurchaseOrderTimeline::datesOf($order),
            'events' => array_map(static function (array $line): array {
                unset($line['order_id'], $line['order_number']);

                return $line;
            }, $this->lines($events)),
        ];
    }

    /**
     * The logbook of a supplier: the lines of all its orders and the conversations on the supplier itself.
     *
     * @return array{supplier_id: string, events: list<array<string, mixed>>}
     */
    public function ofSupplier(Supplier $supplier): array
    {
        $events = PurchaseOrderEvent::query()
            ->select(self::COLUMNS)
            ->where('supplier_id', $supplier->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();

        return ['supplier_id' => $supplier->id, 'events' => $this->lines($events)];
    }

    /**
     * Shapes logbook lines with the name of who wrote them, the order they belong to and the photo of a photo line.
     *
     * @param  Collection<int, PurchaseOrderEvent>  $events
     * @return list<array<string, mixed>>
     */
    private function lines(Collection $events): array
    {
        $userIds = $events->pluck('created_by')->filter(fn (mixed $id): bool => is_string($id))->unique()->values()->all();
        /** @var array<string, string> $names */
        $names = $userIds === [] ? [] : User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();
        $orderIds = $events->pluck('purchase_order_id')->filter(fn (mixed $id): bool => is_string($id))->unique()->values()->all();
        /** @var array<string, string> $numbers */
        $numbers = $orderIds === [] ? [] : PurchaseOrder::query()->whereIn('id', $orderIds)->pluck('number', 'id')->all();
        $photoEvents = $events->where('kind', PurchaseOrderEvent::PHOTO)->pluck('id')->all();
        /** @var array<string, string> $photos event id => photo id */
        $photos = $photoEvents === [] ? [] : PurchaseOrderPhoto::query()->whereIn('event_id', $photoEvents)->pluck('id', 'event_id')->all();

        return array_values($events->map(fn (PurchaseOrderEvent $event): array => [
            'id' => $event->id,
            'kind' => $event->kind,
            'topic' => $event->topic,
            'channel' => $event->channel,
            'body' => $event->body,
            // jsonb does not keep key order: give every change the same field order.
            'changes' => array_map(static fn (array $change): array => ['field' => $change['field'], 'from' => $change['from'], 'to' => $change['to']], $event->changes),
            'occurred_at' => $event->occurred_at->toIso8601String(),
            'by' => $event->created_by === null ? '' : ($names[$event->created_by] ?? ''),
            // A photo line names its photo; the picture is at …/orders/{order}/photos/{photo_id}.
            'photo_id' => $photos[$event->id] ?? null,
            'order_id' => $event->purchase_order_id,
            'order_number' => $event->purchase_order_id === null ? '' : ($numbers[$event->purchase_order_id] ?? ''),
        ])->all());
    }
}
