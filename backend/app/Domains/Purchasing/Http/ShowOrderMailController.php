<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Mail\PurchaseOrderMailer;
use App\Domains\Purchasing\PurchaseOrder;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/purchasing/orders/{order}/mail: the mail to the supplier as it will go out, to check before sending.
 */
final class ShowOrderMailController
{
    public function __invoke(PurchaseOrder $order, PurchaseOrderMailer $mailer): JsonResponse
    {
        return new JsonResponse($mailer->draft($order), 200, ['Cache-Control' => 'no-store']);
    }
}
