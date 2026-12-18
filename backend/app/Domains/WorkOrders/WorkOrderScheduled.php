<?php

namespace App\Domains\WorkOrders;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A work order got a date and an assignee, or its date, start time or assignee changed (Melding: TAK-0146). Dispatched
 * after the commit, only while the work order is still to do; the push notifications listen to it. `moved` = it was
 * already planned for the same person. Carries what the notification shows, so a listener needs no work order lookup.
 */
final class WorkOrderScheduled
{
    use Dispatchable;

    public function __construct(
        public readonly string $workOrderId,
        public readonly string $number,
        public readonly string $title,
        public readonly string $plannedDate,
        public readonly ?string $startTime,
        public readonly string $assigneeId,
        public readonly ?string $actorId,
        public readonly bool $moved,
    ) {}
}
