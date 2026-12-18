<?php

namespace App\Domains\WorkOrders\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the company that the customer answered the appointment link (confirmed or asked another moment). Queued.
 * Encrypted on the queue: the text carries customer data.
 */
final class AppointmentAnsweredMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  list<string>  $lines
     */
    public function __construct(public readonly string $mailSubject, public readonly array $lines)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(htmlString: implode('', array_map(static fn (string $line): string => '<p>'.nl2br(e($line)).'</p>', $this->lines)));
    }
}
