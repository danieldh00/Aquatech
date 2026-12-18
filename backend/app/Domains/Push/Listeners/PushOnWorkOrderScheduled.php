<?php

namespace App\Domains\Push\Listeners;

use App\Domains\Push\Push;
use App\Domains\Push\PushMessage;
use App\Domains\Push\PushTopic;
use App\Domains\WorkOrders\WorkOrderScheduled;
use Carbon\CarbonImmutable;

/**
 * A work order planned for someone, or moved: a push notification to that person (Melding: TAK-0146), unless they did
 * it themselves. Tapping it opens the work order in the mobile app.
 */
final class PushOnWorkOrderScheduled
{
    public function __construct(private readonly Push $push) {}

    public function handle(WorkOrderScheduled $event): void
    {
        if ($event->actorId === $event->assigneeId) {
            return;
        }
        $date = CarbonImmutable::parse($event->plannedDate, 'Europe/Amsterdam')->locale('nl');
        $day = $date instanceof CarbonImmutable ? $date->isoFormat('dd D MMM') : $event->plannedDate;
        $time = $event->startTime !== null ? ' om '.substr($event->startTime, 0, 5) : '';
        $this->push->notify([$event->assigneeId], new PushMessage(
            PushTopic::WorkOrders,
            $event->moved ? 'Werkorder verzet' : 'Werkorder voor jou ingepland',
            "{$event->number} · {$event->title}\n{$day}{$time}",
            '/werkbonnen/'.$event->workOrderId,
            'werkorder-'.$event->workOrderId,
        ));
    }
}
