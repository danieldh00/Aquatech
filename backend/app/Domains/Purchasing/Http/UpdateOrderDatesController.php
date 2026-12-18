<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderTimeline;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/purchasing/orders/{order}/dates {dates: {field: Y-m-d|null}, note?}: changes dates of a purchase order
 * (Melding: TAK-0036). Only the fields sent change; the logbook keeps the old dates. Answers with the timeline.
 */
final class UpdateOrderDatesController
{
    public function __invoke(UpdateOrderDatesRequest $request, PurchaseOrder $order, PurchaseOrderTimeline $timeline, TimelineData $data): JsonResponse
    {
        $dates = [];
        foreach (array_keys(PurchaseOrderTimeline::DATE_FIELDS) as $field) {
            if ($request->has('dates.'.$field)) {
                $value = $request->input('dates.'.$field);
                $dates[$field] = is_string($value) && $value !== '' ? $value : null;
            }
        }
        /** @var User $actor */
        $actor = $request->user();
        $order = $timeline->changeDates($order, $dates, $request->string('note')->toString(), $actor->id);

        return new JsonResponse($data->of($order));
    }
}
