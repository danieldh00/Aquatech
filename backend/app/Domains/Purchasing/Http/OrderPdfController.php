<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Mail\PurchaseOrderPdf;
use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Http\Response;

/**
 * GET /api/purchasing/orders/{order}/pdf: the purchase order as the supplier gets it (Melding: TAK-0022).
 */
final class OrderPdfController
{
    public function __invoke(PurchaseOrder $order, PurchaseOrderPdf $pdf): Response
    {
        return new Response($pdf->render($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.PurchaseOrderPdf::fileName($order).'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
