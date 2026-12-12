<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Visma\VismaConnector;
use App\Domains\Invoices\Visma\VismaError;
use App\Domains\Invoices\Visma\VismaLogbook;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use Illuminate\Http\JsonResponse;

/**
 * The end of connecting: the return page hands over code and state; the tokens are fetched and kept.
 */
final class VismaCallbackController
{
    public function __invoke(VismaCallbackRequest $request, VismaConnector $connector, VismaSync $sync, VismaSettings $settings, InvoiceSettings $invoicing, VismaLogbook $log, AuditLog $audit): JsonResponse
    {
        $user = Origin::user($request);
        if ($request->filled('error')) {
            $log->record('aanmelding', false, 'Verbinden is afgebroken of geweigerd bij Visma', '', '', Origin::of($request));

            throw new VismaError('refused', 'Verbinden is afgebroken of geweigerd bij Visma.', 409);
        }
        $connector->finish($request->string('state')->toString(), $request->string('code')->toString(), $user);
        $audit->record('visma_verbonden', $user->id);

        return new JsonResponse(VismaView::payload($sync, $settings, $invoicing));
    }
}
