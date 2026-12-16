<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderEvent;
use App\Domains\Purchasing\PurchaseOrderPhoto;
use App\Domains\Purchasing\PurchaseOrderTimeline;
use App\Models\User;

/**
 * The dates, milestone and logbook of a purchase order as the API gives them (Melding: TAK-0036). Newest line first;
 * the logbook shows at most the last 200 lines. A photo line carries the id of its photo.
 */
final class TimelineData
{
    private const int LIMIT = 200;

    /**
     * @return array{order_id: string, status: string, milestone: string|null, dates: array<string, string|null>, events: array<int, array<string, mixed>>}
     */
    public function of(PurchaseOrder $order): array
    {
        $events = PurchaseOrderEvent::query()
            ->select(['id', 'kind', 'topic', 'channel', 'body', 'changes', 'occurred_at', 'created_by'])
            ->where('purchase_order_id', $order->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::LIMIT)
            ->get();
        $userIds = $events->pluck('created_by')->filter(fn (mixed $id): bool => is_string($id))->unique()->values()->all();
        /** @var array<string, string> $names */
        $names = $userIds === [] ? [] : User::query()->whereIn('id', $userIds)->pluck('name', 'id')->all();
        $photoEvents = $events->where('kind', PurchaseOrderEvent::PHOTO)->pluck('id')->all();
        /** @var array<string, string> $photos event id => photo id */
        $photos = $photoEvents === [] ? [] : PurchaseOrderPhoto::query()->where('purchase_order_id', $order->id)->whereIn('event_id', $photoEvents)->pluck('id', 'event_id')->all();

        return [
            'order_id' => $order->id,
            'status' => $order->status,
            'milestone' => $order->milestone,
            'dates' => PurchaseOrderTimeline::datesOf($order),
            'events' => $events->map(fn (PurchaseOrderEvent $event): array => [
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
            ])->values()->all(),
        ];
    }
}
