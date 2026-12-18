<?php

namespace App\Domains\Purchasing\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The tracking code of a supplier that delivers straight to the customer (Melding: TAK-0022, ADR 0128). Queued.
 * Encrypted on the queue: the text carries customer data.
 */
final class SupplierTrackingMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly string $mailSubject, public readonly string $text)
    {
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
}
