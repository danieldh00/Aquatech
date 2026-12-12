<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Refunds\Refunds;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Staff give (part of) an online payment back without a return: a payment that came in after cancelling, goodwill.
 * Never more than the payment still holds.
 */
final class RefundOrderController
{
    public function __invoke(Request $request, string $order, Refunds $refunds): JsonResponse
    {
        $request->validate([
            'amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $found = WebOrder::query()->select(['id', 'number'])->find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('retouren.order_not_found'), 'code' => 'order_not_found'], 404);
        }
        /** @var User $actor */
        $actor = $request->user();
        $refund = $refunds->request($found, $request->integer('amount_cents'), null, $request->string('note')->toString(), $actor);

        return new JsonResponse(['refund' => $refund->data(), 'refundable_cents' => $refunds->refundable($found)], 201);
    }
}
