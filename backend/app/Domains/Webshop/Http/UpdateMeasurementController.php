<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\MeasurementSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/webshop/measurement: saves the measurement and advertising IDs of the shop. Switching a tool on or off stays in
 * Beheer > Modules.
 */
final class UpdateMeasurementController
{
    public function __invoke(UpdateMeasurementRequest $request, MeasurementSettings $measurement, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $measurement->save($request->ids());
        $saved = $measurement->ids();
        $audit->record('webshop.measurement_updated', $actor->id, [
            'analytics' => $saved['analytics_id'] !== '', 'clarity' => $saved['clarity_id'] !== '', 'ads' => $saved['ads_id'] !== '', 'tag_manager' => $saved['tag_manager_id'] !== '',
        ]);

        return new JsonResponse(['measurement' => $measurement->overview()]);
    }
}
