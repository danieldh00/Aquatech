<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Visma\VismaError;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sends now what still has to go (one batch).
 */
final class SyncVismaController
{
    public function __invoke(Request $request, VismaSync $sync, VismaSettings $settings, InvoiceSettings $invoicing, AuditLog $audit): JsonResponse
    {
        $out = $sync->sync(Origin::of($request));
        if ($out['skipped'] === 'paused') {
            throw new VismaError('paused', 'De koppeling staat op pauze: hervat hem eerst.', 409);
        }
        if ($out['skipped'] !== null) {
            throw new VismaError('not_connected', 'Deze omgeving is niet verbonden met Visma.', 409);
        }
        if ($out['sent'] > 0) {
            $audit->record('facturen_naar_visma', Origin::user($request)->id, ['count' => $out['sent']]);
        }

        return new JsonResponse([...$out, 'status' => VismaView::payload($sync, $settings, $invoicing)]);
    }
}
