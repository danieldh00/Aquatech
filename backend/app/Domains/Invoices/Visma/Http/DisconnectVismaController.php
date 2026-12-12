<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Visma\VismaConnector;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Breaks the connection; `revoked` says whether Visma withdrew the access too.
 */
final class DisconnectVismaController
{
    public function __invoke(Request $request, VismaConnector $connector, VismaSync $sync, VismaSettings $settings, InvoiceSettings $invoicing, AuditLog $audit): JsonResponse
    {
        $user = Origin::user($request);
        $revoked = $connector->disconnect($user);
        $audit->record('visma_verbroken', $user->id, ['revoked' => $revoked]);

        return new JsonResponse([...VismaView::payload($sync, $settings, $invoicing), 'revoked' => $revoked]);
    }
}
