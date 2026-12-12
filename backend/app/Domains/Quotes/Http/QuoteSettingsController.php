<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteSettings;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The quote settings (GET for everyone with `offertes`, the editor needs the rates) and saving them (PUT, right
 * `beheer`).
 */
final class QuoteSettingsController
{
    public function show(QuoteSettings $settings): JsonResponse
    {
        return new JsonResponse($settings->get());
    }

    public function update(QuoteSettingsRequest $request, QuoteSettings $settings, AuditLog $audit): JsonResponse
    {
        $user = QuoteAccess::user($request);
        if (! $user->hasRight('beheer')) {
            throw new AccessDeniedHttpException;
        }
        $saved = $settings->save($request->validated());
        $audit->record('offerte_instellingen_gewijzigd', $user->id);

        return new JsonResponse($saved);
    }

}
