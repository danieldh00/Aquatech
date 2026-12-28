<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Refunds\Refunds;
use App\Models\User;
use App\Support\Http\Idempotency;
use Illuminate\Http\JsonResponse;

/**
 * Staff give (part of) an online payment back without a return: a payment that came in after cancelling, goodwill.
 * Never more than the payment still holds. With an `Idempotency-Key` a retry after a lost answer returns the first refund
 * instead of paying back twice (Melding: TAK-0529).
 */
final class RefundOrderController
{
    public function __invoke(RefundOrderRequest $request, string $order, Refunds $refunds): JsonResponse
    {
        $found = WebOrder::query()->select(['id', 'number'])->find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('retouren.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        /** @var User $actor */
        $actor = $request->user();
        $amount = $request->integer('amount_cents');
        $note = $request->string('note')->toString();

        return Idempotency::once($request, 'webshop.orders.refund:'.$found->id, $actor->id, hash('sha256', $amount.'|'.$note), static function () use ($refunds, $found, $amount, $note, $actor): JsonResponse {
            $refund = $refunds->request($found, $amount, null, $note, $actor);

            return new JsonResponse(['refund' => $refund->data(), 'refundable_cents' => $refunds->refundable($found)], 201);
        });
    }
}
