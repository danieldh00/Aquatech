<?php

namespace App\Domains\Webshop\Returns;

use App\Domains\Invoices\Invoice;
use App\Domains\Mail\MailAccount;
use App\Domains\Settings\CompanyProfile;
use App\Domains\Webshop\Orders\WebOrder;
use App\Domains\Webshop\Orders\WebOrderLine;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mails at each step of a return (ADR 0090), as in the old shop: the customer hears about the request, the decision and
 * the completion; the shop gets a note of a new request (company e-mail address). Texts as the old shop: ReturnText. Through the queue, after the commit.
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
        $orderLines = WebOrderLine::query()->select(['id', 'code', 'name'])->whereIn('id', $return->lines->pluck('web_order_line_id')->all())->get()->keyBy('id');
        $lines = [];
        foreach ($return->lines as $line) {
            $orderLine = $orderLines->get($line->web_order_line_id);
            if ($orderLine !== null) {
                $lines[] = ['code' => (string) $orderLine->code, 'name' => (string) $orderLine->name, 'requested_qty' => (int) $line->requested_qty, 'qty' => (int) $line->qty];
            }
        }
        $profile = $this->company->get();
        // An order with an invoice per delivery can have more than one credit note.
        $credits = $return->status === WebReturn::COMPLETED
            ? Invoice::query()->select(['number', 'status'])->where('web_return_id', $return->id)->where('kind', Invoice::CREDIT)->orderBy('created_at')->orderBy('id')->get()->all()
            : [];
        $mailed = [
            'number' => $return->number,
            'status' => $return->status,
            'order_number' => $order->number,
            'name' => $order->name,
            'email' => $order->email,
            'reason' => $return->reason,
            'note' => $return->note,
            'decision_note' => $return->decision_note,
            'lines' => $lines,
            'return_address' => $profile['address'],
            'credit' => $credits === [] ? null : [
                'number' => implode(' en ', array_filter(array_map(static fn (Invoice $credit): string => (string) $credit->number, $credits))),
                'status' => in_array(Invoice::DRAFT, array_map(static fn (Invoice $credit): string => $credit->status, $credits), true) ? Invoice::DRAFT : Invoice::FINAL,
                'several' => count($credits) > 1,
            ],
        ];
        $replyTo = filter_var($profile['email'], FILTER_VALIDATE_EMAIL) !== false ? $profile['email'] : null;
        $mail = function (string $kind) use ($mailed, $replyTo): ReturnStatusMail {
            $text = $kind === 'melding' ? ReturnText::company($mailed) : ReturnText::customer($mailed);

            return new ReturnStatusMail(kind: $kind, number: $mailed['number'], mailSubject: $text['subject'], paragraphs: $text['paragraphs'], replyAddress: $kind === 'melding' ? null : $replyTo);
        };

        Mail::to($order->email)->queue($mail($return->status));
        if ($return->status === WebReturn::REQUESTED && $replyTo !== null) {
            Mail::to($replyTo)->queue($mail('melding'));
        }
    }
}
