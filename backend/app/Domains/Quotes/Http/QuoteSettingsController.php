<?php

namespace App\Domains\Quotes\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Quotes\QuoteSettings;
use Illuminate\Http\JsonResponse;

/**
 * The quote settings (GET for everyone with `offertes`, the editor needs the rates) and saving them (PUT, right
 * `instellingen.bewerken`). Amounts the user may not see are left out of the answer (SensitiveData); saving without
 * them keeps the stored values.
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
        $saved = $settings->save($request->validated() + $settings->get());
        $audit->record('offerte_instellingen_gewijzigd', $user->id);

        return new JsonResponse($saved);
    }
}
