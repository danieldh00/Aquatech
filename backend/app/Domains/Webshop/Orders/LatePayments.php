<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Audit\AuditLog;
use App\Domains\Mail\MailAccount;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Refunds\Refunds;
use App\Domains\Webshop\Returns\ReturnRefused;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * A payment that must not count: it arrived on an order that was already cancelled, or it is a second payment of an
 * order that is already paid (old app: audit T-08, T-17), or its amount is no longer what is due. The money goes back at once (a refund row, sent by the queue),
 * and the customer gets one mail that says so (LatePaymentText). The refund never waits for the mail and a mail error
 * never undoes or blocks the refund.
 */
final class LatePayments
{
    public const string DOUBLE = 'dubbel';

    public const string CANCELLED = 'geannuleerd';

    /** The amount due changed after the payment page was opened. */
    public const string AMOUNT = 'bedrag';

    public function __construct(
        private readonly Refunds $refunds,
        private readonly AuditLog $audit,
        private readonly MailAccount $mail,
        private readonly CompanyProfile $company,
    ) {}

    /**
     * Refunds a payment that must not count and tells the customer. Call once per payment, in the transaction in which it
     * turns paid: a failure of the database then undoes both, and the next check of the payment does it again.
     *
     * @param  'dubbel'|'geannuleerd'|'bedrag'  $reason
     */
    public function handle(WebOrder $order, string $providerPaymentId, int $amountCents, string $reason): void
    {
        $this->audit->record(match ($reason) {
            self::DOUBLE => 'webshop_payment_duplicate',
            self::CANCELLED => 'webshop_payment_after_cancel',
            self::AMOUNT => 'webshop_payment_wrong_amount',
        }, null, ['order' => $order->number, 'payment' => $providerPaymentId]);

        $refunded = false;
        try {
            $this->refunds->request($order, $amountCents, null, match ($reason) {
                self::DOUBLE => 'Dubbele betaling',
                self::CANCELLED => 'Betaling na annulering',
                self::AMOUNT => 'Bedrag klopt niet meer',
            }, null, $providerPaymentId, $reason);
            $refunded = true;
        } catch (ReturnRefused $exception) {
            // Stays visible for the admin: the refund can still be started by hand at the order.
            Log::error('Webshop late payment: refund not requested, refund by hand', ['order' => $order->number, 'payment' => $providerPaymentId, 'error' => $exception->getMessage()]);
        }

        DB::afterCommit(function () use ($order, $amountCents, $reason, $refunded): void {
            try {
                $this->notify($order, $amountCents, $reason, $refunded);
            } catch (Throwable $exception) {
                Log::warning('Webshop late payment mail not queued', ['order' => $order->number, 'error' => $exception::class]);
            }
        });
    }

    /**
     * @param  'dubbel'|'geannuleerd'|'bedrag'  $reason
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
