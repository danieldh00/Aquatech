<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The quote settings (GET for everyone with `offertes`, the editor needs the rates) and saving them (PUT, right
 * `beheer`). The internal cost per hour and the margin norm only go to a user with `nacalculatie` (null otherwise),
 * like every cost price.
 */
final class QuoteSettingsController
{
    public function show(Request $request, QuoteSettings $settings): JsonResponse
    {
        $values = $settings->get();
        if (! QuoteAccess::user($request)->hasRight('gegevens.marges')) {
            $values = ['hourly_cost_cents' => null, 'min_margin_bp' => null] + $values;
        }

        return new JsonResponse($values);
    }

    public function update(QuoteSettingsRequest $request, QuoteSettings $settings, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::user($request);
        if (! $user->hasRight('instellingen.bewerken')) {
            throw new AccessDeniedHttpException;
        }
        $saved = $settings->save($request->validated());
        $audit->record('offerte_instellingen_gewijzigd', $user->id);

        return new JsonResponse($saved);
    }
}
