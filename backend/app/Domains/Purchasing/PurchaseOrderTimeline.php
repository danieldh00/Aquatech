<?php

namespace App\Domains\Purchasing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Status buttons, dates and logbook of a purchase order (Melding: TAK-0036). The dates are those of the order itself:
 * confirmed, ready, shipped and expected arrival. A status button sets its date (today unless another date is given)
 * and the milestone; every change writes a logbook line that keeps the old date.
 */
final class PurchaseOrderTimeline
{
    /** The dates of an order, in the order of the flow, with their Dutch label. */
    public const array DATE_FIELDS = [
        'confirmed_on' => 'Bevestigd',
        'ready_on' => 'Gereed',
        'shipped_on' => 'Verzonden',
        'expected_on' => 'Aankomst',
    ];

    /** The status buttons and the date each one sets, in the order of the flow. */
    public const array MILESTONES = [
        'bevestigd' => 'confirmed_on',
        'gereed' => 'ready_on',
        'verzonden' => 'shipped_on',
    ];

    /** Orders that are placed and not finished: only these get status buttons and date changes. */
    private const array ACTIVE = [PurchaseOrder::ORDERED, PurchaseOrder::PARTLY_RECEIVED];

    /**
     * Presses a status button: the date of that milestone becomes `$on` (today when null) and the milestone moves to
     * it, unless the order is already further (pressing Bevestigd after Verzonden only corrects the date). A tap that
     * changes nothing (a double tap) writes no logbook line.
     */
    public function reach(PurchaseOrder $order, string $milestone, ?CarbonImmutable $on, ?string $actorId): PurchaseOrder
    {
        $field = self::MILESTONES[$milestone] ?? null;
        if ($field === null) {
            throw new PurchasingConflict('milestone', PurchasingText::get('timeline.unknown_milestone'));
        }
        $date = ($on ?? CarbonImmutable::now('Europe/Amsterdam'))->format('Y-m-d');

        return DB::transaction(function () use ($order, $milestone, $field, $date, $actorId): PurchaseOrder {
            $order = $this->lockedActive($order);
            $changes = $this->apply($order, [$field => $date]);
            $position = array_flip(array_keys(self::MILESTONES));
            $advances = $position[$milestone] > ($position[$order->milestone ?? ''] ?? -1);
            if ($changes === [] && ! $advances) {
                return $order;
            }
            if ($advances) {
                $order->milestone = $milestone;
            }
            $order->save();
            $this->log($order, PurchaseOrderEvent::STATUS, '', PurchasingText::get('timeline.status_'.$milestone), $changes, null, $actorId);

            return $order;
        });
    }

    /**
     * Changes dates of the order. Only the given fields change; null empties a date. Writes one logbook line with the
     * dates that really changed and the note (no change and no note: nothing is written).
     *
     * @param  array<string, string|null>  $dates  field => Y-m-d or null
     */
    public function changeDates(PurchaseOrder $order, array $dates, string $note, ?string $actorId): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $dates, $note, $actorId): PurchaseOrder {
            $order = $this->lockedActive($order);
            $changes = $this->apply($order, $dates);
            if ($changes === [] && $note === '') {
                return $order;
            }
            $order->save();
            $this->log($order, PurchaseOrderEvent::DATES, '', $note, $changes, null, $actorId);

            return $order;
        });
    }

    /**
     * Records a conversation with a supplier (shared from WhatsApp, pasted or typed) in the logbook. With an order the
     * line is on that order and the ticked dates change on it (the old date stays in the line); without an order the
     * line is only on the supplier and changes no dates. The order must be of that supplier and still open.
     *
     * @param  array<string, string|null>  $dates  field => Y-m-d or null
     */
    public function recordConversation(string $supplierId, ?PurchaseOrder $order, string $topic, string $channel, string $body, CarbonImmutable $occurredAt, array $dates, ?string $actorId): PurchaseOrderEvent
    {
        if ($order === null) {
            if ($dates !== []) {
                throw new PurchasingConflict('order', PurchasingText::get('timeline.dates_need_order'));
            }

            return $this->write($supplierId, null, $topic, $channel, $body, [], $occurredAt, $actorId);
        }

        return DB::transaction(function () use ($supplierId, $order, $topic, $channel, $body, $occurredAt, $dates, $actorId): PurchaseOrderEvent {
            $order = $this->lockedActive($order);
            if ($order->supplier_id !== $supplierId) {
                throw new PurchasingConflict('supplier', PurchasingText::get('timeline.other_supplier'));
            }
            $changes = $this->apply($order, $dates);
            if ($changes !== []) {
                $order->save();
            }

            return $this->write($supplierId, $order->id, $topic, $channel, $body, $changes, $occurredAt, $actorId);
        });
    }

    /**
     * Writes a conversation line on a supplier and, when given, one of its orders.
     *
     * @param  list<array{field: string, from: string|null, to: string|null}>  $changes
     */
    private function write(string $supplierId, ?string $orderId, string $topic, string $channel, string $body, array $changes, CarbonImmutable $occurredAt, ?string $actorId): PurchaseOrderEvent
    {
        return PurchaseOrderEvent::query()->create([
            'supplier_id' => $supplierId,
            'purchase_order_id' => $orderId,
            'kind' => PurchaseOrderEvent::CONVERSATION,
            'topic' => $topic,
            'channel' => $channel,
            'body' => $body,
            'changes' => $changes,
            'occurred_at' => $occurredAt,
            'created_by' => $actorId,
        ]);
    }

    /**
     * The dates of an order as Y-m-d (or null), keyed by field.
     *
     * @return array<string, string|null>
     */
    public static function datesOf(PurchaseOrder $order): array
    {
        $dates = [];
        foreach (array_keys(self::DATE_FIELDS) as $field) {
            $value = $order->getAttribute($field);
            $dates[$field] = $value instanceof CarbonImmutable ? $value->format('Y-m-d') : null;
        }

        return $dates;
    }

    /**
     * Sets the given dates on the (locked) order and lists what changed, with the old value.
     *
     * @param  array<string, string|null>  $dates
     * @return list<array{field: string, from: string|null, to: string|null}>
     */
    private function apply(PurchaseOrder $order, array $dates): array
    {
        $before = self::datesOf($order);
        $changes = [];
        foreach ($dates as $field => $value) {
            if (! array_key_exists($field, self::DATE_FIELDS) || $before[$field] === $value) {
                continue;
            }
            $order->setAttribute($field, $value);
            $changes[] = ['field' => $field, 'from' => $before[$field], 'to' => $value];
        }

        return $changes;
    }

    /**
     * Writes a logbook line on the order (and so on its supplier).
     *
     * @param  list<array{field: string, from: string|null, to: string|null}>  $changes
     */
    public function log(PurchaseOrder $order, string $kind, string $channel, string $body, array $changes, ?CarbonImmutable $occurredAt, ?string $actorId): PurchaseOrderEvent
    {
        return PurchaseOrderEvent::query()->create([
            'supplier_id' => $order->supplier_id,
            'purchase_order_id' => $order->id,
            'kind' => $kind,
            'channel' => $channel,
            'body' => $body,
            'changes' => $changes,
            'occurred_at' => $occurredAt ?? CarbonImmutable::now(),
            'created_by' => $actorId,
        ]);
    }

    /** The order locked for the change; only a placed, unfinished order can be changed here. */
    private function lockedActive(PurchaseOrder $order): PurchaseOrder
    {
        $locked = PurchaseOrder::query()->lockForUpdate()->findOrFail($order->id);
        if (! in_array($locked->status, self::ACTIVE, true)) {
            throw new PurchasingConflict('status', PurchasingText::get('timeline.not_active'));
        }

        return $locked;
    }
}
