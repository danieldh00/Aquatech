<?php

namespace App\Domains\Webshop\Http\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailAccount;
use App\Domains\Quotes\Quote;
use App\Domains\Webshop\Orders\OrderConfirmations;
use App\Domains\Webshop\Orders\OrderData;
use App\Domains\Webshop\Orders\OrderRefused;
use App\Domains\Webshop\Orders\WebOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sends the confirmation of an order to the customer once more, as the order is now (Melding: TAK-0544). A shop order that waits
 * for its online payment has none yet: its confirmation says that the money came in.
 */
final class ResendConfirmationController
{
    public function __invoke(Request $request, string $order, OrderConfirmations $confirmations, MailAccount $mail, AuditLog $audit): JsonResponse
    {
        $found = OrderData::find($order) ?? throw new OrderRefused(404, 'order_not_found');
        $paid = $found->pay_status === WebOrder::PAY_PAID;
        $reason = match (true) {
            $found->status === WebOrder::CANCELLED => 'confirmation_cancelled',
            ! $paid && $found->source === WebOrder::SOURCE_SHOP && $found->payment_method === WebOrder::ONLINE => 'confirmation_unpaid',
            trim($found->email) === '' => 'confirmation_no_email',
            $mail->source() === 'none' => 'confirmation_no_mail',
            default => null,
        };
        if ($reason !== null) {
            throw new OrderRefused(409, $reason);
        }
        $quote = $found->quote_id === null || $paid ? null : Quote::query()->whereKey($found->quote_id)->value('number');
        $queued = is_string($quote) ? $confirmations->sendForQuote($found->id, $quote, notice: false) : $confirmations->send($found->id, $paid, notice: false);
        if (! $queued) {
            throw new OrderRefused(503, 'confirmation_failed');
        }

        /** @var User $actor */
        $actor = $request->user();
        $audit->record('webshop.order_confirmation_resent', $actor->id, ['order' => $found->number]);

        return new JsonResponse(['email' => $found->email]);
    }
}
