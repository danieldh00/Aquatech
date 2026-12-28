<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Invoices\WebOrderInvoicer;
use App\Domains\Webshop\Orders\OrderCancellation;
use App\Domains\Webshop\Orders\OrderCancelledNotices;
use App\Domains\Webshop\Orders\OrderCancelledText;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Refunds\PaidBack;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Cancels a new order and frees its stock. A paid order is cancelled only once its whole payment went back
 * (`paid_needs_refund`, or `refund_running` while the refund is on its way), or when only the deposit of its quote paid it. While a payment can still become paid, cancelling waits: the provider is asked first, and a
 * payment that is still running gives 409. The cancelling itself is OrderCancellation (also used by the hourly round).
 */
final class CancelOrderController
{
    public function __invoke(CancelOrderRequest $request, string $order, OrderCancellation $cancellation, OrderPayments $payments, WebOrderInvoicer $invoicer, OrderCancelledNotices $notices, AuditLog $audit): JsonResponse
    {
        $found = OrderData::find($order);
        if ($found === null) {
            return new JsonResponse(['message' => __('webshop.order_not_found'), 'code' => 'not_found'], 404);
        }
        if ($found->status === WebOrder::NEW && $payments->running($found)) {
            $payments->sync($found);
            $found = OrderData::find($found->id);
            abort_if($found === null, 404);
            if ($found->pay_status !== WebOrder::PAY_PAID && $payments->running($found)) {
                return new JsonResponse(['message' => __('webshop.payment_running'), 'code' => 'payment_running'], 409);
            }
        }
        if ($found->pay_status === WebOrder::PAY_PAID && ! $payments->coveredByDeposit($found)) {
            $code = match (PaidBack::state($found->id)) {
                'terugbetaald' => null,
                'onderweg' => 'refund_running',
                null => 'paid_needs_refund',
            };
            if ($code !== null) {
                return new JsonResponse(['message' => __('webshop.'.$code), 'code' => $code], 409);
            }
        }

        /** @var User $actor */
        $actor = $request->user();
        $outcome = $cancellation->cancel($found, $actor);
        if ($outcome === 'running') {
            return new JsonResponse(['message' => __('webshop.payment_running'), 'code' => 'payment_running'], 409);
        }
        if ($outcome === 'addition_paid') {
            return new JsonResponse(['message' => __('webshop.addition_paid', ['number' => (string) $invoicer->paidSupplement($found->id)]), 'code' => 'addition_paid'], 409);
        }
        if ($outcome !== 'cancelled') {
            return new JsonResponse(['message' => __('webshop.not_cancellable'), 'code' => 'not_cancellable'], 409);
        }

        $mailed = $request->boolean('send_mail') && $notices->send($found->id, OrderCancelledText::CANCELLED, $request->string('reason')->value());
        $audit->record('webshop.order_cancelled', $actor->id, ['order' => $found->number, 'mailed' => $mailed]);
        $fresh = OrderData::find($found->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines), 'mailed' => $mailed]);
    }
}
