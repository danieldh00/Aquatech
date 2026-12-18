<?php

namespace App\Domains\Webshop\Orders;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The proof of delivery of a dropshipping order (ADR 0093), to the address the customer gave for it. A fixed text with
 * only the order number and the track & trace code: that address is not verified, so the shop never passes on text
 * of the customer to it (as in the old shop).
 * Encrypted on the queue: the text carries customer data.
 */
final class ShipmentProofMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $number,
        public readonly ?string $trackingCode,
        public readonly ?string $trackingUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->trackingCode !== null
            ? "Bestelling {$this->number} is onderweg (volgcode {$this->trackingCode})"
            : "Bestelling {$this->number} is onderweg");
    }

    public function content(): Content
    {
        $number = e($this->number);
        $tracking = $this->trackingCode !== null && $this->trackingUrl !== null
            ? '<p>Volg het pakket met de code <strong>'.e($this->trackingCode).'</strong>: <a href="'.e($this->trackingUrl).'">pakket volgen</a></p>'
            : '<p>Zodra we de volgcode hebben, sturen we hem toe.</p>';

        return new Content(htmlString: <<<HTML
            <p>Bestelling {$number} is onderweg naar de ontvanger.</p>
            {$tracking}
            HTML);
    }
}
