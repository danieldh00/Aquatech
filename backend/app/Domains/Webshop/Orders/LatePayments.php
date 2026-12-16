<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailAccount;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Refunds\Refunds;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A payment that must not count: it arrived on an order that was already cancelled, or it is a second payment of an
 * order that is already paid (old app: audit T-08, T-17). The money goes back at once (a refund row, sent by the queue),
 * and the customer gets one mail that says so (LatePaymentText). The refund never waits for the mail and a mail error
 * never undoes or blocks the refund.
 */
final class LatePayments
{
    public function __construct(
        private readonly Refunds $refunds,
        private readonly AuditLog $audit,
        private readonly MailAccount $mail,
        private readonly CompanyProfile $company,
    ) {}

    /**
     * Refunds a payment that must not count and tells the customer. Call once per payment, when it turns paid.
     *
     * @param  'dubbel'|'geannuleerd'  $reason
     */
    public function handle(WebOrder $order, string $providerPaymentId, int $amountCents, string $reason): void
    {
        $this->audit->record($reason === 'dubbel' ? 'webshop_payment_duplicate' : 'webshop_payment_after_cancel', null, ['order' => $order->number, 'payment' => $providerPaymentId]);

        $refunded = false;
        try {
            $this->refunds->request($order, $amountCents, null, $reason === 'dubbel' ? 'Dubbele betaling' : 'Betaling na annulering', null);
            $refunded = true;
        } catch (Throwable $exception) {
            // Stays visible for the admin: the refund can still be started by hand at the order.
            Log::error('Webshop late payment: refund not requested, refund by hand', ['order' => $order->number, 'payment' => $providerPaymentId, 'error' => $exception::class]);
        }

        try {
            $this->notify($order, $amountCents, $reason, $refunded);
        } catch (Throwable $exception) {
            Log::warning('Webshop late payment mail not queued', ['order' => $order->number, 'error' => $exception::class]);
        }
    }

    /**
     * @param  'dubbel'|'geannuleerd'  $reason
     */
    private function notify(WebOrder $order, int $amountCents, string $reason, bool $refunded): void
    {
        if ($this->mail->source() === 'none' || filter_var($order->email, FILTER_VALIDATE_EMAIL) === false) {
            return;
        }
        $text = LatePaymentText::mail(['number' => $order->number, 'name' => $order->name, 'amount_cents' => $amountCents, 'reason' => $reason, 'refunded' => $refunded]);
        $companyAddress = $this->company->get()['email'];
        $replyTo = filter_var($companyAddress, FILTER_VALIDATE_EMAIL) !== false ? $companyAddress : null;
        Mail::to($order->email)->queue(new LatePaymentMail($order->number, $text['subject'], $text['paragraphs'], $replyTo));
    }
}
