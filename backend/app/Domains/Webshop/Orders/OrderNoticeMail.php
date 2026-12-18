<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The notice of a new webshop order to the company address, as the old shop sent it (OrderConfirmationText::company).
 * Encrypted in the queue: it holds the name and address of the customer.
 */
final class OrderNoticeMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  list<string>  $paragraphs
     */
    public function __construct(public readonly string $number, public readonly string $mailSubject, public readonly array $paragraphs)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(htmlString: MailTemplate::html($this->paragraphs));
    }
}
