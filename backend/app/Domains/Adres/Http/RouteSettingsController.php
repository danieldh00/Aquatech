<?php

namespace App\Domains\Adres\Http;

use App\Domains\Adres\Route\DrivingRoute;
use App\Domains\Adres\Route\RouteSettings;
use App\Domains\Adres\Route\RouteUnavailable;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Beheer > Koppelingen > Reistijd (TAK-0364): show and store the route service, and test the key. The key never comes
 * back; the audit never holds it.
 */
final class RouteSettingsController
{
    public function show(RouteSettings $settings): JsonResponse
    {
        return new JsonResponse(['route' => $settings->view()]);
    }

    public function update(RouteSettingsRequest $request, RouteSettings $settings, AuditLog $audit): JsonResponse
    {
        $input = $request->validated();
        $key = is_string($input['api_key'] ?? null) ? $input['api_key'] : null;
        $settings->save($request->boolean('enabled'), $key);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('route.updated', $actor->id, ['enabled' => $request->boolean('enabled'), 'key_changed' => $key !== null && trim($key) !== '']);

        return new JsonResponse(['route' => $settings->view()]);
    }

    /** Looks up one fixed route between two towns: a refused key comes back as a readable error. */
    public function test(RouteSettings $settings, DrivingRoute $route): JsonResponse
    {
        if (! $settings->ready()) {
            return new JsonResponse(['ok' => false, 'message' => 'Zet de koppeling aan, vul een API-sleutel in en sla op.']);
        }
        try {
            $route->check();
        } catch (RouteUnavailable $exception) {
            return new JsonResponse(['ok' => false, 'message' => $exception->getMessage()]);
        }

        return new JsonResponse(['ok' => true, 'message' => 'Verbinding met de kaartdienst werkt.']);
    }
}
