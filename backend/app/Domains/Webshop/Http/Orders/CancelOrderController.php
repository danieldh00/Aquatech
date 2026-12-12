<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderPayments;
use App\Domains\Webshop\Orders\OrderStock;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a new order and frees its stock. A paid order is not cancelled here: that needs a refund (follows with
 * returns and refunds). While a payment can still become paid, cancelling waits: the provider is asked first, and a
 * payment that is still running gives 409. Conditional updates, so a double click never cancels twice, and stock that
 * an expired payment already freed is not freed again.
 */
final class CancelOrderController
{
    public function __invoke(Request $request, string $order, OrderStock $stock, OrderPayments $payments, AuditLog $audit): JsonResponse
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
        if ($found->pay_status === WebOrder::PAY_PAID) {
            return new JsonResponse(['message' => __('webshop.paid_needs_refund'), 'code' => 'paid_needs_refund'], 409);
        }

        $outcome = DB::transaction(function () use ($found, $stock, $payments): string {
            // Locked, so a payment that starts at the same moment either is stored before (then: running) or sees
            // the cancelled order and is not stored (OrderPayments::start).
            WebOrder::query()->whereKey($found->id)->lockForUpdate()->value('id');
            if ($payments->running($found)) {
                return 'running';
            }
            $update = fn () => DB::table('web_orders')
                ->where('id', $found->id)
                ->where('tenant_id', $found->tenant_id)
                ->where('status', WebOrder::NEW);
            // Still holding stock: cancel and free it.
            $holding = $update()
                ->where(fn (Builder $query) => $query->whereNull('pay_status')->orWhereIn('pay_status', [WebOrder::PAY_OPEN, WebOrder::PAY_FAILED]))
                ->update(['status' => WebOrder::CANCELLED, 'cancelled_at' => now(), 'updated_at' => now()]);
            if ($holding === 1) {
                $stock->release($found);

                return 'cancelled';
            }
            // The expired payment already freed the stock.
            $expired = $update()
                ->where('pay_status', WebOrder::PAY_EXPIRED)
                ->update(['status' => WebOrder::CANCELLED, 'cancelled_at' => now(), 'updated_at' => now()]);

            return $expired === 1 ? 'cancelled' : 'refused';
        });
        if ($outcome === 'running') {
            return new JsonResponse(['message' => __('webshop.payment_running'), 'code' => 'payment_running'], 409);
        }
        if ($outcome !== 'cancelled') {
            return new JsonResponse(['message' => __('webshop.not_cancellable'), 'code' => 'not_cancellable'], 409);
        }

        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_cancelled', $actor->id, ['order' => $found->number]);
        $fresh = OrderData::find($found->id);
        abort_if($fresh === null, 404);

        return new JsonResponse(['order' => OrderData::full($fresh, $fresh->lines)]);
    }
}
