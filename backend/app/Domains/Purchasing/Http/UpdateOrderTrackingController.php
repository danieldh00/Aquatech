<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Mail\PurchaseOrderMailer;
use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/purchasing/orders/{order}/tracking {code}: the tracking code of the supplier for a customer order; the
 * customer gets it by mail once per code when the supplier delivers at the customer (Melding: TAK-0022).
 */
final class UpdateOrderTrackingController
{
    public function __invoke(Request $request, PurchaseOrder $order, PurchaseOrderMailer $mailer, OrderData $data): JsonResponse
    {
        $request->validate(['code' => ['present', 'nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9 ._\/-]*$/']]);
        /** @var User $actor */
        $actor = $request->user();
        $result = $mailer->setTracking($order, $request->string('code')->toString(), $actor->id);

        return new JsonResponse([...$data->detail($result['order']), 'tracking_mailed' => $result['mailed']]);
    }
}
