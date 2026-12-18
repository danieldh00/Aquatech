<?php

namespace App\Domains\Webshop\Orders;

use App\Domains\Mail\MailTemplate;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The shipping mail of one shipment (ADR 0059) with the text of the old shop (ShipmentText): what is in it, the track &
 * trace link when the carrier gave one, and what stays on backorder. For pickup it says the order is ready. Encrypted in
 * the queue: a guest's personal link carries the access token of the order.
 */
final class ShipmentMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    /**
     * @param  list<string>  $paragraphs  the text of the old shop (ShipmentText)
     */
    public function __construct(
        public readonly string $number,
        public readonly bool $pickup,
        public readonly bool $complete,
        public readonly ?string $trackingCode,
        public readonly string $mailSubject,
        public readonly array $paragraphs,
        public readonly ?string $replyAddress = null,
    ) {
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
