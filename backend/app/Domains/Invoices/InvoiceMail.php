<?php

namespace App\Domains\Invoices;

use App\Domains\Invoices\Pdf\InvoicePdf;
use App\Domains\Mail\ForSalesKind;
use App\Domains\Mail\KnowsWhenQueued;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Throwable;

/**
 * An invoice by e-mail with the PDF attached. Queued (ADR 0019); the PDF is drawn when the mail is sent, so the queue
 * never carries the file.
 * Encrypted on the queue: the text carries customer data.
 */
final class InvoiceMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use ForSalesKind, KnowsWhenQueued, Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $invoiceId, public readonly string $mailSubject, public readonly string $text, public readonly ?int $sentBefore = null, public readonly ?string $sentToBefore = null)
    {
        $this->queuedAt = now()->getTimestamp();
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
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

    /**
     * The queue gave up: the invoice goes back to the mail before this one, if any, and says why. The address is
     * not in the text: not everybody who sees the invoice may see it.
     */
    public function failed(?Throwable $error): void
    {
        $invoice = Invoice::query()->select(['id', 'sent_at', 'sent_to'])->find($this->invoiceId);
        if ($invoice !== null && ! $this->mailedAgainSince($invoice->sent_at)) {
            Invoice::query()->whereKey($invoice->id)->update(['sent_at' => self::moment($this->sentBefore ?? null), 'sent_to' => $this->sentToBefore ?? $invoice->sent_to, 'send_error' => 'De mail kon niet worden verstuurd. Controleer het adres en verstuur de factuur opnieuw.']);
        }
    }
}
