<?php

namespace App\Domains\Webshop\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Settings\Modules;
use App\Domains\Webshop\MeasurementSettings;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * PUT /api/webshop/measurement: saves the Google Analytics and Clarity IDs. Switching a tool on or off stays in
 * Beheer > Modules.
 */
final class UpdateMeasurementController
{
    public function __invoke(UpdateMeasurementRequest $request, MeasurementSettings $measurement, Modules $modules, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $analytics = $request->string('analytics_id')->toString();
        $clarity = $request->string('clarity_id')->toString();
        $measurement->save($analytics, $clarity);
        $audit->record('webshop.measurement_updated', $actor->id, ['analytics' => $analytics !== '', 'clarity' => $clarity !== '']);

        return new JsonResponse(['measurement' => [...$measurement->ids(), 'analytics_on' => $modules->isOn('webshop-analytics'), 'clarity_on' => $modules->isOn('webshop-clarity')]]);
    }
}
