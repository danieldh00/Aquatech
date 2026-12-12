<?php

namespace App\Domains\Invoices\Visma\Http;

use App\Domains\Invoices\InvoiceSettings;
use App\Domains\Invoices\Visma\VismaSettings;
use App\Domains\Invoices\Visma\VismaSync;
use Illuminate\Http\JsonResponse;

/**
 * The state of the Visma connection for Beheer > Visma.
 */
final class ShowVismaController
{
    public function __invoke(VismaSync $sync, VismaSettings $settings, InvoiceSettings $invoicing): JsonResponse
    {
        return (new JsonResponse(VismaView::payload($sync, $settings, $invoicing)))->header('Cache-Control', 'no-store');
    }
}
