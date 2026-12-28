<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailAccount;
use App\Domains\Settings\CompanyProfile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Queues the mail about a cancelled or lapsed order (Melding: TAK-0544). An order without an e-mail address gets none, and a failure
 * here never undoes the cancelling.
 */
final class OrderCancelledNotices
{
    public function __construct(
        private readonly MailAccount $mail,
        private readonly CompanyProfile $company,
        private readonly OrderConfirmations $confirmations,
    ) {}

    /** @return bool whether a mail was queued */
    public function send(string $orderId, string $kind, string $reason = ''): bool
    {
        try {
            $order = WebOrder::query()->select([...WebOrder::COLUMNS, 'guest_token_sealed'])->find($orderId);
            if ($order === null || trim($order->email) === '' || $this->mail->source() === 'none') {
                return false;
            }
            $text = OrderCancelledText::mail($kind, $order->number, $order->name, $reason, $this->confirmations->pageLink($order) ?? '');
            $company = $this->company->get()['email'];
            Mail::to($order->email)->queue(new OrderCancelledMail($order->number, $text['subject'], $text['paragraphs'], filter_var($company, FILTER_VALIDATE_EMAIL) !== false ? $company : null));

            return true;
        } catch (Throwable $exception) {
            Log::error('Mail about a cancelled order not queued', ['order' => $orderId, 'error' => $exception::class]);

            return false;
        }
    }
}
