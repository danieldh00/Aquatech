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
 * Used material on a work order (the reservation follows): POST adds (idempotent with `client_id`), PUT changes, DELETE removes. Own lines; for
 * colleagues and after Gereed the right `planning`.
 */
final class MaterialsController
{
    public function __construct(private readonly WorkLog $log, private readonly AuditLog $audit) {}

    /**
     * POST /api/workorders/{workOrder}/materials.
     */
    public function store(MaterialRequest $request, WorkOrder $workOrder): JsonResponse
    {
        $user = self::user($request);
        $canPlan = $user->hasRight('planning.bewerken');
        $result = $this->log->addMaterial($workOrder, $request->materialInput(), $user, $canPlan);
        if (! $result['existing']) {
            $this->audit->record('materiaal_geboekt', $user->id, ['werkorder' => $workOrder->number, 'artikel' => $result['entry']->code, 'aantal' => $result['entry']->quantity_hundredths / 100]);
        }

        return new JsonResponse(WorkOrderJson::material($result['entry'], $user->id, $canPlan, $workOrder->isLocked()), $result['existing'] ? 200 : 201);
    }

    /**
     * PUT /api/workorders/{workOrder}/materials/{entry}.
     */
    public function update(MaterialRequest $request, WorkOrder $workOrder, string $entry): JsonResponse
    {
        $user = self::user($request);
        $canPlan = $user->hasRight('planning.bewerken');
        $saved = $this->log->updateMaterial($workOrder, $entry, $request->materialInput(), $user, $canPlan);
        $this->audit->record('materiaal_gewijzigd', $user->id, ['werkorder' => $workOrder->number, 'artikel' => $saved->code, 'aantal' => $saved->quantity_hundredths / 100]);

        return new JsonResponse(WorkOrderJson::material($saved, $user->id, $canPlan, $workOrder->isLocked()));
    }

    /**
     * DELETE /api/workorders/{workOrder}/materials/{entry}.
     */
    public function destroy(Request $request, WorkOrder $workOrder, string $entry): Response
    {
        $user = self::user($request);
        $this->log->removeMaterial($workOrder, $entry, $user, $user->hasRight('planning.bewerken'));
        $this->audit->record('materiaal_verwijderd', $user->id, ['werkorder' => $workOrder->number]);

        return new Response(status: 204);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
