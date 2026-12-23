<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\Instalments\PaymentSchedules;
use Illuminate\Http\JsonResponse;

/** Beheer > Betaalschema's: the schedules, own moments and the default per kind of quote (ADR 0176). */
final class PaymentSchedulesController
{
    public function show(PaymentSchedules $schedules): JsonResponse
    {
        return new JsonResponse($schedules->get());
    }

    public function update(PaymentSchedulesRequest $request, PaymentSchedules $schedules, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::user($request);
        $saved = $schedules->save($request->validated());
        $audit->record('betaalschemas_gewijzigd', $user->id, ['schedules' => count($saved['schedules'])]);

        return new JsonResponse($saved);
    }
}
