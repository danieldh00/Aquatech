<?php

namespace App\Domains\Invoices\Reminders;

use App\Domains\Invoices\InvoiceBook;
use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Mail\ForSalesKind;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Throwable;

/**
 * A payment reminder or dunning letter with the invoice as PDF (ADR 0053). Queued; the PDF is drawn when the mail is
 * sent. When the queue gives up, the step is marked failed, so the invoice card shows it and nobody thinks it went.
 * Encrypted on the queue: the text carries customer data.
 */
final class PaymentReminderMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use ForSalesKind, Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $reminderId,
        public readonly string $invoiceId,
        public readonly string $mailSubject,
        public readonly string $text,
        public readonly ?string $replyAddress,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject, replyTo: $this->replyAddress !== null ? [$this->replyAddress] : []);
    }

    public function content(): Content
    {
        $paragraphs = '';
        foreach (preg_split("/\n{2,}/", $this->text) ?: [] as $paragraph) {
            $paragraphs .= '<p>'.nl2br(e($paragraph)).'</p>';
        }

        return new Content(htmlString: $paragraphs);
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $invoice = app(InvoiceBook::class)->fresh($this->invoiceId);

        return [Attachment::fromData(fn (): string => app(InvoicePdf::class)->render($invoice), InvoicePdf::fileName($invoice))->withMime('application/pdf')];
    }

    public function failed(?Throwable $error): void
    {
        InvoiceReminder::query()->whereKey($this->reminderId)->update(['status' => InvoiceReminder::FAILED, 'reason' => 'De mail kon niet worden verstuurd.']);
    }
}
