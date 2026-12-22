<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/webshop/orders/{order}/payment-received: the bank payment of a prepaid order came in; from now on it can be
 * picked and gets its invoice, just as after an online payment. The body names the amount the employee saw; when that changed nothing is registered.
 */
final class RegisterOrderPaymentController
{
    public function __invoke(RegisterOrderPaymentRequest $request, string $order, OrderPayments $payments): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        /** @var User $actor */
        $actor = $request->user();
        $payments->registerBankPayment($found, $actor, $request->integer('due_cents'));
        $fresh = OrderData::find($found->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines)]);
    }
}
