<?php

namespace App\Domains\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A mail that is already a whole document (the test mail of Beheer > Mail-opmaak): the transport leaves it as it is. */
final class RenderedMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    public function __construct(private readonly string $mailSubject, private readonly string $document) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(htmlString: $this->document);
    }
}
