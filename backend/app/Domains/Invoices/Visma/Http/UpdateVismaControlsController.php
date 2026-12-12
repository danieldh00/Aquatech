<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Visma\VismaLogbook;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use Illuminate\Http\JsonResponse;

/**
 * Pause and resume, and the parts on or off. Every change goes in the log of the connection and the audit log.
 */
final class UpdateVismaControlsController
{
    public function __invoke(VismaControlsRequest $request, VismaSettings $settings, VismaSync $sync, InvoiceSettings $invoicing, VismaLogbook $log, AuditLog $audit): JsonResponse
    {
        $current = $settings->get();
        $input = $request->validated();
        $paused = is_bool($input['paused'] ?? null) ? $input['paused'] : $current['paused'];
        $wanted = is_array($input['parts'] ?? null) ? $input['parts'] : [];
        $parts = $current['parts'];
        $changes = [];
        if ($paused !== $current['paused']) {
            $changes[] = $paused ? 'Koppeling gepauzeerd: er gaat niets meer naar Visma' : 'Koppeling hervat';
        }
        foreach (VismaSettings::PARTS as $key => $label) {
            $on = is_bool($wanted[$key] ?? null) ? $wanted[$key] : $parts[$key];
            if ($on !== $parts[$key]) {
                $changes[] = $label.': '.($on ? 'aan' : 'uit');
            }
            $parts[$key] = $on;
        }
        if ($changes !== []) {
            $settings->save(['paused' => $paused, 'parts' => $parts]);
            foreach ($changes as $message) {
                $log->record('instelling', true, $message, '', '', Origin::of($request));
            }
            $audit->record('visma_bediening', Origin::user($request)->id, ['paused' => $paused, ...$parts]);
        }

        return new JsonResponse(VismaView::payload($sync, $settings, $invoicing));
    }
}
