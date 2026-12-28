<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Invoices\QuoteInvoices;
use App\Domains\Mail\ForSalesKind;
use App\Domains\Mail\MailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\SentMessage;
use Throwable;

/**
 * Confirmation of a webshop order (ADR 0048) with the text of the old shop (OrderConfirmationText): the lines, totals,
 * shipping and address, the personal link and the withdrawal text. Encrypted in the queue: a guest link carries the
 * access token of the order. Replies go to the company address.
 */
final class OrderConfirmationMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use ForSalesKind, Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  list<string>  $paragraphs
     */
    public function __construct(
        public readonly string $number,
        public readonly bool $paid,
        public readonly string $mailSubject,
        public readonly array $paragraphs,
        public readonly ?string $url = null,
        public readonly ?string $vatShiftedNumber = null,
        public readonly ?string $replyAddress = null,
        public readonly ?string $pdfOrderId = null,
        /** @var list<string> */
        public readonly array $depositInvoiceIds = [],
    ) {
        $this->afterCommit();
    }

    /**
     * The confirmation really left: an earlier failure is settled, and the customer has the attached deposit invoices.
     */
    public function send($mailer): ?SentMessage
    {
        $sent = parent::send($mailer);
        WebOrder::query()->where('number', $this->number)->whereNotNull('mail_error')->update(['mail_error' => null]);
        if ($this->depositInvoiceIds !== []) {
            app(QuoteInvoices::class)->markMailed($this->depositInvoiceIds, implode(', ', array_filter(array_column($this->to, 'address'), is_string(...))));
        }

        return $sent;
    }

    /** The queue gave up: the order says so, for the open tasks (Melding: TAK-0540). */
    public function failed(?Throwable $error): void
    {
        WebOrder::query()->where('number', $this->number)->update(['mail_error' => 'De orderbevestiging kon niet worden verstuurd.']);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject, replyTo: $this->replyAddress !== null ? [new Address($this->replyAddress)] : []);
    }

    public function content(): Content
    {
        return new Content(htmlString: MailTemplate::html($this->paragraphs));
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $attachments = [];
        $order = $this->pdfOrderId === null ? null : WebOrder::query()->select(WebOrder::COLUMNS)->whereKey($this->pdfOrderId)->first();
        if ($order !== null) {
            $attachments[] = Attachment::fromData(static fn (): string => app(OrderConfirmationPdf::class)->render($order), OrderConfirmationPdf::fileName($order))->withMime('application/pdf');
        }
        foreach ($this->depositInvoiceIds as $invoiceId) {
            $invoice = app(InvoiceBook::class)->fresh($invoiceId);
            $attachments[] = Attachment::fromData(static fn (): string => app(InvoicePdf::class)->render($invoice), InvoicePdf::fileName($invoice))->withMime('application/pdf');
        }

        return $attachments;
    }
}
