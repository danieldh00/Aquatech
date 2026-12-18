<?php

namespace App\Domains\Planner\Drawing;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Tells the company that a drawing was submitted without an account and waits for a check (as the old application).
 * Queued (ADR 0019); a reply goes to the one who submitted it.
 * Encrypted on the queue: the text carries customer data.
 */
final class DrawingSubmittedMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** Seconds before the worker stops the job; below retry_after of its connection (Melding: TAK-0190). */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(
        public readonly string $planTitle,
        public readonly string $reference,
        public readonly string $name,
        public readonly string $email,
        public readonly string $phone,
        public readonly string $address,
        public readonly string $question,
    ) {
        $this->afterCommit();
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Tekening ter controle: {$this->planTitle}", replyTo: [new Address($this->email, $this->name)]);
    }

    public function content(): Content
    {
        $lines = [
            e($this->name).' heeft zonder account een tekening ingediend en vraagt om een controle.',
            'Plan: '.e($this->planTitle).' (referentie '.e($this->reference).')',
            'E-mail: '.e($this->email),
        ];
        if ($this->phone !== '') {
            $lines[] = 'Telefoon: '.e($this->phone);
        }
        if ($this->address !== '') {
            $lines[] = 'Adres: '.e($this->address);
        }
        if ($this->question !== '') {
            $lines[] = 'Vraag: '.nl2br(e($this->question));
        }
        $lines[] = 'Je vindt de tekening in het Plannenoverzicht onder "Ter controle".';

        return new Content(htmlString: '<p>'.implode('</p><p>', $lines).'</p>');
    }
}
