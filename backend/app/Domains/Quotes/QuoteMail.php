<?php

namespace App\Domains\Quotes;

use App\Domains\Mail\ForSalesKind;
use App\Domains\Mail\KnowsWhenQueued;
use App\Domains\Quotes\Pdf\QuotePdf;
use App\Domains\Quotes\Terms\QuoteTermsFiles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Throwable;

/**
 * A quote by e-mail with the link to the online quote in the text and the PDF and the general terms of its kind attached. Queued (ADR 0019); the PDF is
 * drawn when the mail is sent, so the queue never carries the file.
 * Encrypted on the queue: the text carries customer data.
 */
final class QuoteMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use ForSalesKind, KnowsWhenQueued, Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /** A follow-up of a quote that arrived earlier; false for a mail queued before this field existed. */
    public bool $reminder = false;

    public function __construct(public readonly string $quoteId, public readonly string $mailSubject, public readonly string $text, bool $reminder = false)
    {
        $this->reminder = $reminder;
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
        $quote = app(QuoteBook::class)->fresh($this->quoteId);

        $attachments = [Attachment::fromData(fn (): string => app(QuotePdf::class)->render($quote), QuotePdf::fileName($quote))->withMime('application/pdf')];
        $terms = QuoteTermsFiles::of($quote);
        if ($terms !== null) {
            $attachments[] = Attachment::fromData(static fn (): string => QuoteTermsFiles::bytes($terms), $terms->name)->withMime('application/pdf');
        }

        return $attachments;
    }

    /**
     * The queue gave up: the quote says so, so nobody waits for an answer to a quote the customer never got. The
     * address is not in the text: not everybody who sees the quote may see it. A failed reminder says nothing about the quote.
     */
    public function failed(?Throwable $error): void
    {
        if ($this->reminder) {
            return;
        }
        $quote = Quote::query()->select(['id', 'sent_at'])->find($this->quoteId);
        if ($quote !== null && ! $this->mailedAgainSince($quote->sent_at)) {
            Quote::query()->whereKey($quote->id)->update(['send_error' => 'De mail kon niet worden verstuurd. Controleer het adres en verstuur de offerte opnieuw.']);
        }
    }
}
