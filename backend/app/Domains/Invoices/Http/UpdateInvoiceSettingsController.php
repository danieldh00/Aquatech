<?php

namespace App\Domains\Invoices\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use Illuminate\Http\JsonResponse;

/**
 * Saves the invoice settings and the company details.
 */
final class UpdateInvoiceSettingsController
{
    public function __invoke(InvoiceSettingsRequest $request, InvoiceSettings $settings, AuditLog $audit): JsonResponse
    {
        $input = $request->validated();
        $settings->save(is_array($input['settings'] ?? null) ? $input['settings'] : []);
        $settings->saveProfile(is_array($input['profile'] ?? null) ? $input['profile'] : []);
        $user = $request->user();
        $audit->record('factuurinstellingen_gewijzigd', is_object($user) && is_string($user->id ?? null) ? $user->id : null);

        return (new ShowInvoiceSettingsController)($settings);
    }
}
