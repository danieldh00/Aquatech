<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\PurchaseOrder;
use App\Domains\Purchasing\PurchaseOrderTimeline;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * POST /api/purchasing/orders/{order}/milestone {milestone, date?}: a status button of the order (Melding: TAK-0036).
 * Without a date the date is today (Europe/Amsterdam). Answers with the timeline.
 */
final class ReachOrderMilestoneController
{
    public function __invoke(Request $request, PurchaseOrder $order, PurchaseOrderTimeline $timeline, TimelineData $data): JsonResponse
    {
        $request->validate([
            'milestone' => ['required', 'string', Rule::in(array_keys(PurchaseOrderTimeline::MILESTONES))],
            'date' => ['nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $date = $request->string('date')->toString();
        $on = $date === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Europe/Amsterdam');
        $order = $timeline->reach($order, $request->string('milestone')->toString(), $on instanceof CarbonImmutable ? $on : null, $actor->id);

        return new JsonResponse($data->of($order));
    }
}
