<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Mail\MailAccount;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use App\Domains\Webshop\Refunds\WebOrderRefund;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mails at each step of a return (ADR 0080), as in the old shop: the customer hears about the request, the decision and
 * the completion; the shop gets a note of a new request (company e-mail address). Through the queue, after the commit.
 * A mail never blocks a return: without mail settings, or on a failure, it is logged and the return stands.
 */
final class ReturnMails
{
    public function __construct(private readonly MailAccount $mail, private readonly CompanyProfile $company) {}

    public function send(string $returnId): void
    {
        try {
            $this->queue($returnId);
        } catch (Throwable $exception) {
            Log::error('Return mail not queued', ['return' => $returnId, 'error' => $exception::class]);
        }
    }

    private function queue(string $returnId): void
    {
        if ($this->mail->source() === 'none') {
            Log::warning('Return mail not sent: mail is not set up', ['return' => $returnId]);

            return;
        }
        $return = WebReturn::query()->select(WebReturn::COLUMNS)->with(['lines' => fn ($query) => $query->select(WebReturnLine::COLUMNS)])->find($returnId);
        if ($return === null || $return->status === WebReturn::WITHDRAWN) {
            return;
        }
        $order = WebOrder::query()->select(['id', 'number', 'name', 'email'])->find($return->web_order_id);
        if ($order === null) {
            return;
        }
        $names = WebOrderLine::query()->select(['id', 'name', 'unit'])->whereIn('id', $return->lines->pluck('web_order_line_id')->all())->get()->keyBy('id');
        $lines = [];
        foreach ($return->lines as $line) {
            $orderLine = $names->get($line->web_order_line_id);
            if ($orderLine !== null && $line->qty > 0) {
                $lines[] = ['name' => $orderLine->name, 'qty' => $line->qty, 'unit' => $orderLine->unit];
            }
        }
        $profile = $this->company->get();
        $refund = $return->status === WebReturn::COMPLETED
            ? (int) WebOrderRefund::query()->where('web_return_id', $return->id)->sum('amount_cents')
            : 0;
        $mail = fn (string $kind): ReturnStatusMail => new ReturnStatusMail(
            kind: $kind,
            number: $return->number,
            orderNumber: $order->number,
            name: $order->name,
            email: $order->email,
            lines: $lines,
            note: (string) ($kind === 'melding' ? $return->note : $return->decision_note),
            returnAddress: $profile['address'],
            refundCents: $refund,
        );

        Mail::to($order->email)->queue($mail($return->status));
        if ($return->status === WebReturn::REQUESTED && filter_var($profile['email'], FILTER_VALIDATE_EMAIL) !== false) {
            Mail::to($profile['email'])->queue($mail('melding'));
        }
    }
}
