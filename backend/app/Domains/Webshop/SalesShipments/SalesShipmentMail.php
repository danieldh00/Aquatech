<?php

namespace App\Domains\Webshop\SalesShipments;

use App\Domains\Mail\MailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A customer mail about a sales shipment: planned, underway, date changed or delivered (Melding: TAK-0034). Queued and
 * encrypted in the queue like the other order mails.
 */
final class SalesShipmentMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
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
    public function __construct(public readonly string $mailSubject, public readonly array $paragraphs, public readonly ?string $replyAddress = null)
    {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject, replyTo: $this->replyAddress !== null ? [new Address($this->replyAddress)] : []);
    }

    public function content(): Content
    {
        return new Content(htmlString: MailTemplate::html($this->paragraphs));
    }
}
