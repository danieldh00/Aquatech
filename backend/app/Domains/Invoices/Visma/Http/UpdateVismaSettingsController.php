<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * Saves the choices. Automatic switched on without a date starts today: older invoices are in Visma already.
 */
final class UpdateVismaSettingsController
{
    public function __invoke(VismaSettingsRequest $request, VismaSettings $settings, VismaSync $sync, InvoiceSettings $invoicing, AuditLog $audit): JsonResponse
    {
        $input = $request->validated();
        $since = is_string($input['since'] ?? null) ? $input['since'] : '';
        if ($input['auto_sync'] === true && $since === '') {
            $since = CarbonImmutable::now('Europe/Amsterdam')->toDateString();
        }
        $settings->save([
            'articles' => is_array($input['articles']) ? $input['articles'] : [],
            'terms_of_payment_id' => $input['terms_of_payment_id'] ?? '',
            'auto_sync' => $input['auto_sync'] === true,
            'since' => $since,
        ]);
        $audit->record('visma_instellingen_gewijzigd', Origin::user($request)->id);

        return new JsonResponse(VismaView::payload($sync, $settings, $invoicing));
    }
}
