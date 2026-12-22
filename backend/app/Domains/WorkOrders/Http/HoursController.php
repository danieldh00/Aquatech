<?php

namespace App\Domains\WorkOrders\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\WorkOrders\WorkLog;
use App\Domains\WorkOrders\WorkOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Booked hours on a work order: POST adds (idempotent with `client_id`), PUT changes, DELETE removes. Own lines; for
 * colleagues and after Gereed the right `planning`.
 */
final class HoursController
{
    public function __construct(private readonly WorkLog $log, private readonly AuditLog $audit) {}

    /**
     * POST /api/workorders/{workOrder}/hours.
     */
    public function store(HoursRequest $request, WorkOrder $workOrder): JsonResponse
    {
        $user = self::user($request);
        $canPlan = $user->hasRight('planning.bewerken');
        $result = $this->log->addHours($workOrder, $request->hoursInput(), $user, $canPlan);
        if (! $result['existing']) {
            $this->audit->record('uren_geboekt', $user->id, ['werkorder' => $workOrder->number, 'minuten' => $result['entry']->minutes]);
        }

        return new JsonResponse(WorkOrderJson::hour($result['entry'], $user->id, $canPlan, $workOrder->isLocked()), $result['existing'] ? 200 : 201);
    }

    /**
     * PUT /api/workorders/{workOrder}/hours/{entry}.
     */
    public function update(HoursRequest $request, WorkOrder $workOrder, string $entry): JsonResponse
    {
        $user = self::user($request);
        $canPlan = $user->hasRight('planning.bewerken');
        $saved = $this->log->updateHours($workOrder, $entry, $request->hoursInput(), $user, $canPlan);
        $this->audit->record('uren_gewijzigd', $user->id, ['werkorder' => $workOrder->number, 'minuten' => $saved->minutes]);

        return new JsonResponse(WorkOrderJson::hour($saved, $user->id, $canPlan, $workOrder->isLocked()));
    }

    /**
     * DELETE /api/workorders/{workOrder}/hours/{entry}.
     */
    public function destroy(Request $request, WorkOrder $workOrder, string $entry): Response
    {
        $user = self::user($request);
        $this->log->removeHours($workOrder, $entry, $user, $user->hasRight('planning.bewerken'));
        $this->audit->record('uren_verwijderd', $user->id, ['werkorder' => $workOrder->number]);

        return new Response(status: 204);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
