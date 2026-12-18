<?php

namespace App\Domains\Webshop\QuoteRequests;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * The note to the company that a business customer asked for a quote from the cart (ADR 0094), with the text of the old
 * shop. Reply-to is the customer.
 * Encrypted on the queue: the text carries customer data.
 */
final class QuoteRequestMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $number,
        public readonly string $name,
        public readonly string $company,
        public readonly ?string $email,
        public readonly int $lineCount,
        public readonly int $exclCents,
    ) {}

    public function envelope(): Envelope
    {
        $replyTo = $this->email !== null && filter_var($this->email, FILTER_VALIDATE_EMAIL) !== false ? [new Address($this->email)] : [];

        return new Envelope(subject: 'Offerteaanvraag via de webshop: '.($this->company !== '' ? $this->company : $this->name), replyTo: $replyTo);
    }

    public function content(): Content
    {
        $who = e($this->name).($this->company !== '' ? ' ('.e($this->company).')' : '');
        $amount = number_format($this->exclCents / 100, 2, ',', '.');
        $lines = $this->lineCount === 1 ? 'regel' : 'regels';
        $body = '<p>Een zakelijke klant vroeg via de webshop een offerte aan.</p>'
            .'<p>Klant: '.$who.'<br>E-mail: '.e((string) $this->email).'<br>Offerte: '.e($this->number)." (concept, {$this->lineCount} {$lines}, {$amount} euro excl. btw)</p>"
            .'<p>Controleer de offerte in Offertes en verstuur hem zelf.</p>';

        return new Content(htmlString: $body);
    }
}
